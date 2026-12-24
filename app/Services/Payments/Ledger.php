<?php

namespace App\Services\Payments;

use App\Enums\InvoiceStatus;
use App\Enums\TripStatus;
use App\Models\Invoice;
use App\Models\Trip;
use App\Support\Money;

/**
 * The money story of one trip: what was charged, what came in, what is left.
 * A debit raises what the traveller owes, a credit lowers it. TCS is charged
 * with each invoice, so it goes away again when an open invoice is cancelled.
 */
class Ledger
{
    public const TAGS = [
        'refund' => ['label' => 'Refund', 'direction' => 'credit'],
        'cancellation' => ['label' => 'Cancellation', 'direction' => 'credit'],
        'discount' => ['label' => 'Discount', 'direction' => 'credit'],
        'fee' => ['label' => 'Fee', 'direction' => 'debit'],
        'extra' => ['label' => 'Extra charge', 'direction' => 'debit'],
        // The payout itself. It settles a refund, so it is never income.
        'paid_back' => ['label' => 'Money sent back', 'direction' => 'debit'],
    ];

    /** @return array<int, array{date: string, text: string, tag: ?string, debit: float, credit: float, balance: float, by_hand: bool, id: ?int, by: ?string}> */
    public function lines(Trip $trip): array
    {
        $trip->loadMissing(['payments.invoice', 'ledgerEntries.author', 'invoices']);
        $zone = agency()->timezone;

        $lines = collect([['at' => $trip->created_at, 'text' => "Trip price, {$trip->title}", 'tag' => null, 'debit' => $trip->total, 'credit' => 0.0, 'by_hand' => false, 'id' => null, 'by' => null]]);
        foreach ($trip->invoices->where('tcs', '>', 0)->where('status', '<>', InvoiceStatus::Cancelled) as $invoice) {
            $lines->push(['at' => $invoice->created_at, 'text' => 'TCS '.Tcs::rate($invoice->tcs_percent)." on the {$this->kind($invoice)}", 'tag' => $invoice->number, 'debit' => $invoice->tcs, 'credit' => 0.0, 'by_hand' => false, 'id' => null, 'by' => null]);
        }
        foreach ($trip->payments as $payment) {
            $lines->push(['at' => $payment->paid_at, 'text' => ucfirst($payment->invoice->kind).' received, '.(Cashier::METHODS[$payment->method] ?? $payment->method), 'tag' => $payment->invoice->number,
                'debit' => 0.0, 'credit' => $payment->amount, 'by_hand' => false, 'id' => null, 'by' => null]);
        }
        foreach ($trip->ledgerEntries as $entry) {
            // The day someone picked, at the time they wrote it down, so lines of one day keep their order.
            $lines->push(['at' => $entry->entered_on->shiftTimezone($zone)->setTimeFrom($entry->created_at->timezone($zone)), 'text' => $entry->note ?: self::TAGS[$entry->tag]['label'], 'tag' => self::TAGS[$entry->tag]['label'],
                'debit' => $entry->direction === 'debit' ? $entry->amount : 0.0, 'credit' => $entry->direction === 'credit' ? $entry->amount : 0.0,
                'by_hand' => true, 'id' => $entry->id, 'by' => $entry->author?->name]);
        }

        $balance = 0;

        return $lines->sortBy('at')->values()->map(function (array $line) use (&$balance, $zone) {
            $balance += Money::toMinor($line['debit']) - Money::toMinor($line['credit']);

            return ['date' => $line['at']->setTimezone($zone)->toDateString(), 'balance' => Money::fromMinor($balance)] + $line;
        })->map(fn (array $line) => array_diff_key($line, ['at' => 1]))->all();
    }

    private function kind(Invoice $invoice): string
    {
        return ['full' => 'full payment', 'extra' => 'extra charge'][$invoice->kind] ?? $invoice->kind;
    }

    /**
     * "charged" is all the traveller has to pay, with the TCS in it. "tcs" says how much that is.
     *
     * @return array{charged: float, tcs: float, credited: float, paid: float, sent_back: float, balance: float, overdue: float, next_due: ?array}
     */
    public function summary(Trip $trip): array
    {
        $trip->loadMissing(['payments', 'ledgerEntries', 'invoices']);
        $sentBack = Money::sum($trip->ledgerEntries->where('tag', 'paid_back')->pluck('amount'));
        $debits = $trip->ledgerEntries->where('direction', 'debit')->where('tag', '<>', 'paid_back')->sum('amount');
        $credits = $trip->ledgerEntries->where('direction', 'credit')->sum('amount');
        $paid = Money::sum($trip->payments->pluck('amount'));
        $tcs = Money::sum($trip->invoices->where('status', '<>', InvoiceStatus::Cancelled)->pluck('tcs'));
        $charged = Money::sum([$trip->total, $debits, $tcs]);
        $open = $trip->invoices->whereIn('status', [InvoiceStatus::Draft, InvoiceStatus::Sent]);
        $left = fn (Invoice $invoice) => Money::subtract($invoice->amount, $trip->payments->where('invoice_id', $invoice->id)->sum('amount'));
        $next = $open->sortBy('due_on')->first();

        return [
            'charged' => $charged,
            'tcs' => $tcs,
            'credited' => Money::round($credits),
            'paid' => $paid,
            'sent_back' => $sentBack,
            'balance' => Money::subtract(Money::sum([$charged, $sentBack]), $credits, $paid),
            'overdue' => Money::sum($open->filter(fn (Invoice $invoice) => $invoice->isOverdue())->map($left)),
            'next_due' => $next ? ['id' => $next->id, 'number' => $next->number, 'amount' => $left($next), 'due_on' => $next->due_on?->toDateString()] : null,
        ];
    }

    /** Which list a trip belongs to on the Payments page. */
    public function bucket(Trip $trip): string
    {
        $trip->loadMissing(['invoices', 'ledgerEntries']);
        $open = $trip->invoices->whereIn('status', [InvoiceStatus::Draft, InvoiceStatus::Sent]);

        return match (true) {
            $trip->status === TripStatus::Cancelled, $trip->ledgerEntries->contains('tag', 'refund') => 'refund',
            $open->contains(fn (Invoice $invoice) => $invoice->isOverdue()) => 'overdue',
            $open->contains(fn (Invoice $invoice) => in_array($invoice->kind, ['advance', 'full'], true)) => 'awaiting_advance',
            $open->isNotEmpty() => 'balance_due',
            default => 'settled',
        };
    }
}
