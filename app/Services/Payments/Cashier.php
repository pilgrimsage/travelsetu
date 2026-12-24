<?php

namespace App\Services\Payments;

use App\Enums\InvoiceStatus;
use App\Enums\LeadStatus;
use App\Enums\TripStatus;
use App\Exceptions\UserFacing;
use App\Models\Invoice;
use App\Models\Outreach;
use App\Models\Payment;
use App\Models\Referral;
use App\Models\Trip;
use App\Models\User;
use App\Services\Automation\Automations;
use App\Services\Leads\LeadTimeline;
use App\Services\Messaging\Outbox;
use App\Support\Money;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Takes in money. Every payment, from a gateway or typed in by a person, goes
 * through record(), which is safe to call twice for the same gateway payment.
 */
class Cashier
{
    public const METHODS = [
        'upi' => 'UPI', 'card' => 'Card', 'netbanking' => 'Net banking', 'wallet' => 'Wallet', 'bank_transfer' => 'Bank transfer',
        'cash' => 'Cash', 'cheque' => 'Cheque', 'other' => 'Other',
    ];

    public function __construct(
        private readonly Invoices $invoices,
        private readonly Papers $papers,
        private readonly LeadTimeline $timeline,
        private readonly Automations $automations,
        private readonly Outbox $outbox,
        private readonly Tcs $tcs,
    ) {}

    /**
     * @param  array{gateway?: string, gateway_payment_id?: string, reference?: ?string, note?: ?string, agreement_id?: ?int, paid_at?: ?DateTimeInterface}  $extra
     */
    public function record(Invoice $invoice, float $amount, string $method, array $extra = [], ?User $by = null): Payment
    {
        $amount = Money::round($amount);
        if ($amount <= 0) {
            throw new UserFacing('The amount must be more than zero.');
        }

        [$payment, $isNew, $becamePaid] = DB::transaction(function () use ($invoice, $amount, $method, $extra, $by) {
            // The row lock makes two payments for one invoice wait for each other.
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if (isset($extra['gateway_payment_id'])) {
                $known = Payment::query()->where('gateway', $extra['gateway'])->where('gateway_payment_id', $extra['gateway_payment_id'])->first();
                if ($known !== null) {
                    return [$known, false, false];
                }
            } elseif (! in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Sent], true)) {
                throw new UserFacing('This invoice is already '.$invoice->status->value.'.');
            } elseif ($amount > $this->invoices->remaining($invoice)) {
                throw new UserFacing('That is more than what is left to pay on this invoice.');
            }

            $payment = Payment::query()->create([
                'invoice_id' => $invoice->id, 'trip_id' => $invoice->trip_id, 'customer_id' => $invoice->customer_id,
                'agreement_id' => $extra['agreement_id'] ?? $invoice->agreements()->latest('id')->value('id'),
                'amount' => $amount, 'tcs' => $this->tcs->inPayment($invoice, $amount), 'currency' => $invoice->currency, 'method' => isset(self::METHODS[$method]) ? $method : 'other',
                'gateway' => $extra['gateway'] ?? null, 'gateway_payment_id' => $extra['gateway_payment_id'] ?? null,
                'reference' => $extra['reference'] ?? null, 'note' => $extra['note'] ?? null, 'paid_at' => $extra['paid_at'] ?? now(), 'recorded_by' => $by?->id,
            ]);

            $wasPaid = $invoice->isPaid();
            $isPaid = $this->invoices->remaining($invoice) <= 0;
            if ($isPaid && ! $wasPaid) {
                $invoice->update(['status' => InvoiceStatus::Paid, 'paid_at' => $payment->paid_at]);
            } elseif ($invoice->status === InvoiceStatus::Draft) {
                $invoice->update(['status' => InvoiceStatus::Sent, 'sent_at' => now()]);
            }

            if ($lead = $invoice->lead) {
                $this->timeline->add($lead, 'money', agency()->money($amount, $invoice->currency).' received', "{$invoice->title}, ".self::METHODS[$payment->method], $payment, at: $payment->paid_at, userId: $by?->id);
            }
            if ($isPaid && ! $wasPaid && $invoice->trip) {
                $this->afterInvoicePaid($invoice->trip, $invoice);
            }

            return [$payment, true, $isPaid && ! $wasPaid];
        });

        if ($isNew && $becamePaid) {
            $invoice->refresh()->loadMissing(['trip', 'lead']);
            $this->invoices->cancelLinks($invoice);
            $this->sendReceipt($invoice, $payment);
        }

        return $payment;
    }

    private function afterInvoicePaid(Trip $trip, Invoice $invoice): void
    {
        if ($trip->status === TripStatus::AwaitingAdvance && in_array($invoice->kind, ['advance', 'full'], true)) {
            $trip->update(['status' => TripStatus::Preparing]);

            if ($lead = $trip->lead) {
                $lead->fill([
                    'status' => LeadStatus::Won, 'won_at' => now(), 'booked_amount' => $trip->total, 'lost_at' => null, 'lost_reason' => null,
                    'ai_suggestion' => 'Advance is in. Ask for travel documents and book the suppliers.',
                ])->save();
                $this->timeline->add($lead, 'trip', 'Trip is booked', "{$trip->title}, ".$trip->starts_on->format('j M Y'), $trip);
                Referral::query()->where('lead_id', $lead->id)->update(['status' => 'booked']);
            }
            Outreach::query()->where('customer_id', $trip->customer_id)->whereNull('booked_at')->where('sent_at', '>', now()->subDays(60))->update(['booked_at' => now()]);
            $this->papers->issue($trip, 'voucher');
        }

        if ($trip->status !== TripStatus::Cancelled && $this->papers->whyNot($trip->load('invoices'), 'tax_invoice') === null) {
            $this->papers->issue($trip, 'tax_invoice');
        }
    }

    private function sendReceipt(Invoice $invoice, Payment $payment): void
    {
        $trip = $invoice->trip;
        $lead = $invoice->lead;
        if ($trip === null || $lead === null || ! $this->automations->isOn('advance_receipt') || ! $lead->allowsAutomation('advance_receipt')) {
            return;
        }

        $kind = in_array($invoice->kind, ['advance', 'full'], true) ? 'voucher' : 'tax_invoice';
        $asksPapers = agency()->allows('documents');
        $paper = $trip->papers()->where('kind', $kind)->whereNull('voided_at')->latest('id')->first();
        $text = "Thank you, {$lead->firstName()}. We received ".agency()->money($payment->amount, $payment->currency).' for '.$invoice->title.'.'
            .($kind === 'voucher' ? ' Your booking is confirmed. '.($asksPapers ? 'Next we need a few travel documents, you can upload them here: ' : 'Your trip page is here: ').route('public.trip', $trip->portal_token) : '');

        [$message, $reason] = $this->outbox->reach($lead, $text, [
            'subject' => 'Payment received, '.agency()->name, 'starts_ladder' => false,
            'attachments' => $paper ? [['name' => $this->papers->fileName($paper), 'url' => $this->papers->link($paper), 'mime' => 'application/pdf']] : [],
        ]);
        if ($message === null) {
            $this->automations->failed('advance_receipt', "invoice-{$invoice->id}", "The receipt for {$lead->name} could not go out. {$reason}", $lead);
        } else {
            $this->automations->count('advance_receipt');
            if ($kind === 'voucher' && $asksPapers) {
                $lead->refresh()->update(['gates' => ['ids_requested' => true] + $lead->gates]);
            }
        }
    }
}
