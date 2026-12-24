<?php

namespace App\Services\Payments;

use App\Enums\InvoiceStatus;
use App\Enums\TripStatus;
use App\Exceptions\UserFacing;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Trip;
use App\Services\Activity;
use App\Support\DateRange;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * TCS on trips that are already booked: putting it on or leaving it off, a PAN
 * that arrives later, and the list to pay it to the government with.
 */
class TcsDesk
{
    /** What was collected in a month has to be paid by this day of the next one. */
    public const PAY_BY_DAY = 7;

    public function __construct(private readonly Tcs $tcs, private readonly Invoices $invoices) {}

    /** @return int how many open invoices changed */
    public function collect(Trip $trip, bool $collect, ?string $why = null): int
    {
        if ($collect && ! $this->tcs->isOn()) {
            throw new UserFacing('Switch TCS on in Settings first.');
        }
        if ($trip->status === TripStatus::Cancelled) {
            throw new UserFacing('This trip is cancelled.');
        }
        $trip->update(['collects_tcs' => $collect, 'tcs_note' => $collect ? null : $why]);
        Activity::log('tcs.'.($collect ? 'on' : 'off'), $collect ? "TCS is collected on {$trip->ref}." : "TCS was left off {$trip->ref}: {$why}", $trip);

        return $this->recount($trip);
    }

    /** A PAN brings the rate down on every invoice they did not start to pay. */
    public function rememberPan(Customer $customer, string $pan): int
    {
        $customer->update(['pan' => $pan]);

        return $this->recountFor($customer);
    }

    public function recountFor(Customer $customer): int
    {
        return $customer->trips()->where('collects_tcs', true)->where('status', '<>', TripStatus::Cancelled)->get()->sum(fn (Trip $trip) => $this->recount($trip));
    }

    /**
     * Works out the TCS on the open invoices again. An invoice with money on it
     * keeps its rate, because that TCS is already collected.
     */
    private function recount(Trip $trip): int
    {
        $percent = $trip->collects_tcs ? $this->tcs->percentFor($trip->customer()->first()) : 0.0;

        $changed = DB::transaction(fn () => $trip->invoices()->whereIn('status', [InvoiceStatus::Draft, InvoiceStatus::Sent])->whereDoesntHave('payments')->lockForUpdate()->get()
            ->filter(function (Invoice $invoice) use ($percent) {
                $price = $invoice->price();
                $tcs = $this->tcs->on($price, $percent);

                return $invoice->fill(['amount' => Money::sum([$price, $tcs]), 'tcs' => $tcs, 'tcs_percent' => $percent])->isDirty() && $invoice->save();
            }));
        // A payment page that is open somewhere still asks for the old amount.
        $changed->each(fn (Invoice $invoice) => $this->invoices->cancelLinks($invoice));

        return $changed->count();
    }

    /** What an accountant needs to pay it and to file the return: one line for each payment with TCS in it. */
    public function register(DateRange $range): Collection
    {
        return $range->onTime(Payment::query(), 'paid_at')->where('tcs', '>', 0)->with(['customer', 'trip', 'invoice'])->oldest('paid_at')->oldest('id')->get()->map(function (Payment $payment) {
            $day = $payment->paid_at->toImmutable()->setTimezone(agency()->timezone);

            return [
                'day' => $day->toDateString(), 'customer' => $payment->customer?->name, 'pan' => $payment->customer?->taxPan(), 'trip' => $payment->trip?->title, 'destination' => $payment->trip?->destination,
                'invoice' => $payment->invoice->number, 'amount' => $payment->amount, 'percent' => $payment->invoice->tcs_percent, 'tcs' => $payment->tcs, 'pay_by' => $this->payBy($day)->toDateString(),
            ];
        });
    }

    public function collectedIn(DateRange $range): float
    {
        return (float) $range->onTime(Payment::query(), 'paid_at')->sum('tcs');
    }

    /**
     * The TCS of last month, while there is still time to pay it.
     *
     * @return array{amount: float, from: CarbonImmutable, to: CarbonImmutable, pay_by: CarbonImmutable}|null
     */
    public function toPayNow(): ?array
    {
        $today = agency()->today();
        if ($today->day > self::PAY_BY_DAY) {
            return null;
        }
        $from = $today->startOfMonth()->subMonth();
        $to = $from->endOfMonth()->startOfDay();
        $amount = $this->collectedIn(DateRange::of('custom', $from->toDateString(), $to->toDateString()));

        return $amount > 0 ? ['amount' => $amount, 'from' => $from, 'to' => $to, 'pay_by' => $this->payBy($from)] : null;
    }

    private function payBy(CarbonImmutable $day): CarbonImmutable
    {
        return $day->startOfMonth()->addMonth()->setDay(self::PAY_BY_DAY);
    }
}
