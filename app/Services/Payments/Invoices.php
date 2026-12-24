<?php

namespace App\Services\Payments;

use App\Enums\Channel;
use App\Enums\InvoiceStatus;
use App\Exceptions\UserFacing;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\PaymentLink;
use App\Models\Trip;
use App\Models\User;
use App\Services\Leads\LeadTimeline;
use App\Services\Messaging\Outbox;
use App\Support\Money;
use App\Support\Sequence;
use Carbon\CarbonInterface;

/**
 * Writes invoices, sends them and chases them.
 */
class Invoices
{
    private const TITLES = ['advance' => 'Advance', 'balance' => 'Balance', 'full' => 'Full payment', 'extra' => 'Extra charge'];

    public function __construct(
        private readonly Outbox $outbox,
        private readonly GatewayManager $gateways,
        private readonly LeadTimeline $timeline,
        private readonly Tcs $tcs,
    ) {}

    /** $price is for the trip. TCS comes on top when the trip collects it. */
    public function make(Trip $trip, string $kind, float $price, CarbonInterface $dueOn, ?User $by = null, ?string $title = null): Invoice
    {
        $percent = $trip->collects_tcs ? $this->tcs->percentFor($trip->customer) : 0.0;
        $tcs = $this->tcs->on($price, $percent);
        $number = agency()->setting('payments.invoice_prefix').'-'.str_pad((string) Sequence::next('invoice', startAt: 1001), 4, '0', STR_PAD_LEFT);

        return Invoice::query()->create([
            'number' => $number, 'trip_id' => $trip->id, 'lead_id' => $trip->lead_id, 'customer_id' => $trip->customer_id,
            'kind' => $kind, 'title' => ($title ?? self::TITLES[$kind]).", {$trip->title}", 'amount' => Money::sum([$price, $tcs]), 'currency' => $trip->currency,
            'tcs' => $tcs, 'tcs_percent' => $percent, 'due_on' => $dueOn, 'created_by' => $by?->id,
        ]);
    }

    /**
     * Change an open invoice. Its TCS follows a new price at the same rate.
     *
     * @param  array{title?: string, price?: float|int|string, due_on?: string, note?: ?string}  $data
     */
    public function change(Invoice $invoice, array $data): void
    {
        if (! in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Sent], true)) {
            throw new UserFacing('Only an open invoice can be changed.');
        }
        $was = $invoice->amount;
        if (isset($data['price'])) {
            $price = Money::round($data['price']);
            $tcs = $this->tcs->on($price, $invoice->tcs_percent);
            $invoice->fill(['amount' => Money::sum([$price, $tcs]), 'tcs' => $tcs]);
            if ($invoice->amount !== $was && $invoice->amount <= (float) $invoice->payments()->sum('amount')) {
                throw new UserFacing('The traveller already paid that much or more on this invoice.');
            }
        }
        $invoice->fill(array_diff_key($data, ['price' => 1]))->save();

        // An open gateway page still asks for the old amount.
        if ($invoice->amount !== $was) {
            $this->cancelLinks($invoice);
        }
    }

    /** What is still to be paid on this invoice. */
    public function remaining(Invoice $invoice): float
    {
        return max(0, Money::subtract($invoice->amount, $invoice->payments()->sum('amount')));
    }

    /**
     * Send the payment page to the traveller.
     *
     * @throws UserFacing when no channel takes the message
     */
    public function send(Invoice $invoice, ?Channel $channel = null, ?User $by = null): Message
    {
        if (! in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Sent], true)) {
            throw new UserFacing('Only an open invoice can be sent.');
        }
        $lead = $invoice->lead ?? $invoice->trip?->lead ?? throw new UserFacing('There is no lead linked to this invoice.');
        $amount = agency()->money($this->remaining($invoice), $invoice->currency);
        $name = $invoice->customer?->firstName() ?? $lead->firstName();
        $tcs = $invoice->tcs > 0 ? ' (with '.agency()->money($invoice->tcs, $invoice->currency).' TCS)' : '';
        $text = "Hi {$name}, here is the payment link for {$invoice->title}: {$amount}{$tcs}, due ".$invoice->due_on?->format('j M Y').".\n\n".route('public.pay', $invoice->token);
        $options = ['subject' => "Invoice {$invoice->number}, ".agency()->name, 'meta' => ['invoice_id' => $invoice->id], 'starts_ladder' => false];

        if ($channel !== null) {
            $conversation = $this->outbox->open($lead, $channel) ?? throw new UserFacing("This traveller has no {$channel->label()} contact.");
            $message = $this->outbox->send($conversation, $text, $by ? 'user' : 'system', $by, $options);
        } else {
            [$message, $reason] = $this->outbox->reach($lead, $text, $options, $by ? 'user' : 'system', $by);
            $message ?? throw new UserFacing($reason ?? 'The invoice could not be sent.');
        }

        $this->open($invoice);
        $this->timeline->add($lead, 'money', "Payment link sent for {$invoice->number}", "{$invoice->title}, {$amount}", $invoice);

        return $message;
    }

    /** From now on it counts as asked for: it can become overdue and gets reminders. */
    public function open(Invoice $invoice): void
    {
        $invoice->update(['status' => InvoiceStatus::Sent, 'sent_at' => $invoice->sent_at ?? now()]);
    }

    /**
     * Says that a payment is due. An invoice that was never sent counts as sent
     * after this, because the message holds the link to pay.
     *
     * @throws UserFacing when no channel takes the message
     */
    public function remind(Invoice $invoice, ?User $by = null, ?int $daysBefore = null): Message
    {
        if (! in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Sent], true)) {
            throw new UserFacing('Only an open invoice can be sent.');
        }
        $lead = $invoice->lead ?? $invoice->trip?->lead ?? throw new UserFacing('There is no lead linked to this invoice.');

        $amount = agency()->money($this->remaining($invoice), $invoice->currency);
        $when = match (true) {
            $invoice->isOverdue() => 'was due on '.$invoice->due_on->format('j M'),
            $invoice->due_on === null => 'is open',
            default => 'is due on '.$invoice->due_on->format('j M'),
        };
        [$message, $reason] = $this->outbox->reach($lead, "Hi {$lead->firstName()}, a gentle reminder that {$amount} for {$invoice->title} {$when}. You can pay here: ".route('public.pay', $invoice->token),
            ['subject' => "Reminder, invoice {$invoice->number}", 'starts_ladder' => false], $by ? 'user' : 'system', $by);
        $message ?? throw new UserFacing($reason ?? 'The reminder could not be sent.');

        $invoice->update(['status' => InvoiceStatus::Sent, 'sent_at' => $invoice->sent_at ?? now(), 'reminders' => [...$invoice->reminders, ['at' => now()->toIso8601String(), 'days_before' => $daysBefore]]]);

        return $message;
    }

    public function cancel(Invoice $invoice): void
    {
        if ($invoice->isPaid()) {
            throw new UserFacing('A paid invoice can\'t be cancelled. Add a refund to the ledger instead.');
        }
        $this->cancelLinks($invoice);
        $invoice->update(['status' => InvoiceStatus::Cancelled]);
    }

    /** The gateway page for what is left to pay, or null without a gateway. */
    public function gatewayLink(Invoice $invoice): ?PaymentLink
    {
        $current = $this->gateways->current();
        if ($current === null) {
            return null;
        }
        [$gateway, $integration, $name] = $current;
        $amount = $this->remaining($invoice);

        $open = $invoice->links()->where('status', 'created')->where('gateway', $name)->where('amount', $amount)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()->addHour()))->latest('id')->first();
        if ($open !== null) {
            return $open;
        }

        $this->cancelLinks($invoice);

        return $invoice->links()->create(['gateway' => $name, 'amount' => $amount] + $gateway->createLink($invoice, $amount, $integration));
    }

    public function cancelLinks(Invoice $invoice): void
    {
        $current = $this->gateways->current();
        foreach ($invoice->links()->where('status', 'created')->get() as $link) {
            if ($current !== null && $current[2] === $link->gateway) {
                // An old link that can't be cancelled must not block new work.
                rescue(fn () => $current[0]->cancelLink($link, $current[1]), report: false);
            }
            $link->update(['status' => 'cancelled']);
        }
    }
}
