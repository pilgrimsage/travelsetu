<?php

namespace App\Services\Automation;

use App\Enums\InvoiceStatus;
use App\Enums\TripStatus;
use App\Exceptions\UserFacing;
use App\Jobs\ReadMail;
use App\Jobs\SyncAds;
use App\Models\Agency;
use App\Models\Appointment;
use App\Models\Campaign;
use App\Models\FollowUp;
use App\Models\Integration;
use App\Models\Invoice;
use App\Models\Itinerary;
use App\Models\Lead;
use App\Models\Trip;
use App\Models\TripItem;
use App\Models\WebhookEvent;
use App\Services\Ads\AdPlatforms;
use App\Services\AfterSales\AfterSales;
use App\Services\AfterSales\Reviews;
use App\Services\Billing\BillingDesk;
use App\Services\Calendar\AppointmentDesk;
use App\Services\Calls\CallDesk;
use App\Services\Connections\Connector;
use App\Services\Leads\FollowUpLadder;
use App\Services\Marketing\Audiences;
use App\Services\Messaging\Outbox;
use App\Services\Notifications\Notices;
use App\Services\Payments\Invoices;
use App\Services\Trips\TravelPack;
use App\Services\Trips\TripDesk;
use App\Services\Trips\TripReadiness;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Everything that happens by itself with time. Runs for one agency at a time,
 * see App\Jobs\RunAgencyWork. Every message here goes out once per subject,
 * so running a step twice is harmless.
 */
class ScheduledWork
{
    /** Local hours for messages to travellers. They never get an automatic one at night. */
    private const MORNING = 10;

    private const EVENING = 19;

    private const KEEP_WEBHOOK_DAYS = 30;

    /** What a message is called when it can't go out. The name of the traveller comes after it. */
    private const MESSAGES = [
        'appointment_reminder' => 'The reminder before the call with', 'quote_unopened' => 'The question about the quote for', 'balance_reminder' => 'The payment reminder for',
        'document_request' => 'The request for documents to', 'departure_wish' => 'The good wishes for', 'review_request' => 'The question about the trip of',
    ];

    public function __construct(
        private readonly Automations $automations,
        private readonly FollowUpLadder $ladder,
        private readonly Outbox $outbox,
        private readonly CallDesk $calls,
        private readonly Invoices $invoices,
        private readonly TravelPack $pack,
        private readonly TripReadiness $readiness,
        private readonly TripDesk $trips,
        private readonly Reviews $reviews,
        private readonly AfterSales $afterSales,
        private readonly Audiences $audiences,
        private readonly BillingDesk $billing,
        private readonly AppointmentDesk $appointments,
        private readonly Connector $connector,
        private readonly AdPlatforms $ads,
        private readonly Notices $notices,
    ) {}

    public function everyFiveMinutes(): void
    {
        $this->each([$this->followUps(...), $this->appointmentReminders(...), fn () => $this->calls->placeDue(), $this->readMail(...), $this->lookAtAds(...)]);
    }

    public function hourly(): void
    {
        $this->each([
            fn () => $this->afterSales->runDue(),
            ...$this->onceADay('night', 1, 24, [fn () => $this->trips->moveByDate(), fn () => $this->audiences->fill(), fn () => $this->billing->runDaily(), fn () => $this->calls->forgetOld(), $this->closeOldAppointments(...), $this->forgetWebhooks(...)]),
            ...$this->onceADay('connections', 6, 24, [fn () => $this->connector->checkAll()]),
            ...$this->onceADay('departures', 7, 12, [$this->departureWishes(...)]),
            ...$this->onceADay('alerts', 8, 24, [$this->supplierAlerts(...), $this->packApprovals(...)]),
            ...$this->onceADay('messages', self::MORNING, self::EVENING, [$this->balanceReminders(...), $this->documentRequests(...), $this->reviewRequests(...)]),
            ...($this->isDaytime() ? [$this->unopenedQuotes(...)] : []),
        ]);
    }

    private function isDaytime(): bool
    {
        $hour = agency()->now()->hour;

        return $hour >= self::MORNING && $hour < self::EVENING;
    }

    /**
     * Daily work runs at the first chance after its hour, so an outage in the
     * morning never skips a day.
     *
     * @param  array<int, Closure>  $work
     * @return array<int, Closure>
     */
    private function onceADay(string $name, int $from, int $until, array $work): array
    {
        $now = agency()->now();

        return $now->hour >= $from && $now->hour < $until && Cache::add('daily:'.agency()->id.":{$name}:{$now->toDateString()}", true, now()->addDays(2)) ? $work : [];
    }

    /** The automatic rungs of the follow-up ladder. */
    public function followUps(): void
    {
        $this->oneByOne(collect($this->ladder->claimDue()), function (int $id) {
            $followUp = FollowUp::query()->with('lead')->find($id);
            $lead = $followUp?->lead;
            $local = agency()->now();
            if ($lead === null) {
                return;
            }
            // Night-time reminders wait until the morning.
            if ($local->hour < Agency::MESSAGES_FROM || $local->hour >= Agency::MESSAGES_UNTIL) {
                $followUp->update(['status' => 'pending', 'due_at' => agency()->daytime($local)]);
                $this->ladder->syncLead($lead);

                return;
            }
            if (! $lead->status->isOpen() || ! $this->ladder->isOnFor($lead)) {
                $this->ladder->complete($followUp, 'skipped', 'Reminders are off for this lead');

                return;
            }

            $text = strtr((string) FollowUpLadder::rung($followUp->rung)['message'], ['{name}' => $lead->firstName(), '{dest}' => $lead->destination ?? 'your']);
            [$message, $reason] = $this->outbox->reach($lead, $text, ['starts_ladder' => false, 'meta' => ['rung' => $followUp->rung]]);
            $this->ladder->complete($followUp, $message ? 'sent' : 'failed', $reason, $message?->id);
            $message && $this->automations->count('follow_up_ladder');
        });
    }

    public function appointmentReminders(): void
    {
        $hours = collect(agency()->setting('booking.reminder_hours'))->map(fn ($h) => (int) $h)->filter()->sortDesc();
        if ($hours->isEmpty() || ! $this->automations->isOn('appointment_reminder')) {
            return;
        }

        $this->oneByOne(Appointment::query()->with('lead')->whereIn('status', ['pending', 'confirmed'])->whereBetween('starts_at', [now(), now()->addHours($hours->max())])->get(), function (Appointment $appointment) use ($hours) {
            $left = now()->diffInMinutes($appointment->starts_at) / 60;
            // The smallest reminder that is due now, so a late start sends one message, not two.
            $due = $hours->filter(fn (int $h) => $left <= $h)->last();
            $lead = $appointment->lead;
            if ($due === null || $lead === null || in_array($due, $appointment->reminders, true) || ! $lead->allowsAutomation('appointment_reminder')) {
                return;
            }
            $this->write('appointment_reminder', "appointment-{$appointment->id}-{$due}-{$appointment->starts_at->getTimestamp()}", $appointment, $lead, $this->appointments->reminderText($appointment));
            $appointment->update(['reminders' => $hours->filter(fn (int $h) => $h >= $due)->merge($appointment->reminders)->unique()->values()->all()]);
        });
    }

    /** A quote nobody opened gets one nudge, and a person hears about it. */
    public function unopenedQuotes(): void
    {
        $hours = (int) $this->automations->config('quote_unopened', 'hours', 48);

        $this->oneByOne(Itinerary::query()->whereHas('lead', fn ($q) => $q->open())->with(['lead', 'latestSent'])
            ->whereHas('latestSent', fn ($q) => $q->whereNull('viewed_at')->whereNull('approved_at')->whereBetween('sent_at', [now()->subDays(10), now()->subHours($hours)]))->get(), function (Itinerary $itinerary) use ($hours) {
                $lead = $itinerary->lead;
                $version = $itinerary->latestSent;
                if (! $lead->allowsAutomation('quote_unopened')) {
                    return;
                }
                $this->once('quote_unopened', "version-{$version->id}", $lead, $lead->name, function () use ($lead, $version, $hours) {
                    $lead->update(['needs_human' => true, 'needs_human_reason' => 'Nobody has opened the quote in '.($hours % 24 === 0 ? $hours / 24 .' '.Str::plural('day', $hours / 24) : "{$hours} ".Str::plural('hour', $hours)).'.']);
                    $this->reach($lead, "Hi {$lead->firstName()}, did my {$lead->destination} plan reach you? Here it is again: ".route('public.itinerary', $version->token));
                });
            });
    }

    /**
     * On the chosen days before an invoice is due. The balance of a booking
     * goes out this way for the first time, when nobody has sent it by hand.
     */
    public function balanceReminders(): void
    {
        $days = collect(agency()->setting('payments.reminder_days'))->map(fn ($d) => (int) $d)->unique();
        if ($days->isEmpty() || ! $this->automations->isOn('balance_reminder')) {
            return;
        }

        $today = agency()->today();
        $this->oneByOne(Invoice::query()->with(['lead', 'trip.lead', 'customer', 'payments'])->where('kind', '<>', 'advance')->whereBetween('due_on', [$today, $today->addDays($days->max())])
            ->where(fn ($q) => $q->where('status', InvoiceStatus::Sent)->orWhere(fn ($q) => $q->where('status', InvoiceStatus::Draft)->where('kind', 'balance')))
            ->whereHas('trip', fn ($q) => $q->booked())->get(), function (Invoice $invoice) use ($days, $today) {
                $left = (int) $today->diffInDays($invoice->due_on);
                // The closest day that has come. When the server was down on that day, it still goes out the day after.
                $before = $days->filter(fn (int $day) => $left <= $day)->min();
                $lead = $invoice->lead ?? $invoice->trip->lead;
                // Made after that day: they have only just heard about it.
                if ($lead === null || ! $lead->allowsAutomation('balance_reminder') || $invoice->created_at->gt(agency()->localTime($invoice->due_on->subDays($before)->toDateString().' '.self::MORNING.':00'))) {
                    return;
                }
                $this->once('balance_reminder', "invoice-{$invoice->id}-{$before}", $invoice, $lead->name, fn () => $this->invoices->remind($invoice, null, $before));
            });
    }

    public function documentRequests(): void
    {
        $days = (int) $this->automations->config('document_request', 'days', 15);

        $this->oneByOne(Trip::query()->with([...TripReadiness::WITH, 'lead', 'customer'])->whereIn('status', [TripStatus::Preparing, TripStatus::Ready])->whereBetween('starts_on', [agency()->today()->addDay(), agency()->today()->addDays($days)])->get(), function (Trip $trip) {
            if ($this->readiness->missingList($trip) !== [] && ($trip->lead === null || $trip->lead->allowsAutomation('document_request'))) {
                $this->once('document_request', "trip-{$trip->id}", $trip, $trip->customer->name, fn () => $this->pack->askForMissing($trip) !== null);
            }
        });
    }

    /** What is not booked yet, by email to whoever looks after the trip, and again each week while it is open. The bell shows it all the time. */
    public function supplierAlerts(): void
    {
        $days = (int) $this->automations->config('supplier_alert', 'days', 21);
        $today = agency()->today();

        $this->oneByOne(Trip::query()->with(['items', 'customer', 'owner'])->whereIn('status', [TripStatus::Preparing, TripStatus::Ready])->whereBetween('starts_on', [$today, $today->addDays($days)])->get(), function (Trip $trip) use ($today) {
            $open = $trip->items->whereIn('status', ['pending', 'requested']);
            if ($open->isEmpty()) {
                return;
            }
            $left = (int) $today->diffInDays($trip->starts_on);
            $this->automations->once('supplier_alert', "trip-{$trip->id}-week-".max(1, (int) ceil($left / 7)), function () use ($trip, $open, $left) {
                $list = $open->map(fn (TripItem $item) => $item->name.($item->vendor ? " ({$item->vendor})" : '').($item->status === 'requested' ? ', asked but not confirmed' : ', not asked yet'))->implode("\n");
                $this->notices->tell($trip->owner, "{$open->count()} ".Str::plural('thing', $open->count())." not booked yet for {$trip->customer->name}", "{$trip->title} leaves on {$trip->starts_on->format('j M')}, ".($left === 0 ? 'today' : "in {$left} ".Str::plural('day', $left)).". Still open:\n{$list}", route('bookings.show', $trip), 'Open the trip');
            }, $trip);
        });
    }

    /** The travel papers wait for a yes. */
    public function packApprovals(): void
    {
        $days = (int) $this->automations->config('pack_approval', 'days', 3);
        $today = agency()->today();

        $this->oneByOne(Trip::query()->with(['customer', 'owner'])->whereIn('status', [TripStatus::Preparing, TripStatus::Ready])->whereNull('pack_approved_at')->whereBetween('starts_on', [$today, $today->addDays($days)])->get(), function (Trip $trip) {
            $this->automations->once('pack_approval', "trip-{$trip->id}", fn () => $this->notices->tell($trip->owner, "Approve the travel papers for {$trip->customer->name}", "{$trip->title} leaves on {$trip->starts_on->format('j M')}. Check the papers and approve them, so they can go to the traveller.", route('documents.show', $trip), 'Check the papers'), $trip);
        });
    }

    public function departureWishes(): void
    {
        $this->oneByOne(Trip::query()->with(['lead', 'customer', 'owner'])->whereIn('status', [TripStatus::Preparing, TripStatus::Ready, TripStatus::Travelling])->whereDate('starts_on', agency()->today())->get(), function (Trip $trip) {
            if ($trip->lead === null || ! $trip->lead->allowsAutomation('departure_wish')) {
                return;
            }
            $phones = array_filter([$trip->owner?->phone ? "{$trip->owner->name} {$trip->owner->phone}" : null, agency()->support_phone]);
            $text = "Have a wonderful trip, {$trip->lead->firstName()}! ".($phones ? 'If you need anything on the way: '.implode(' or ', $phones).'. ' : '').'Your travel papers are here: '.route('public.trip', $trip->portal_token);
            $this->write('departure_wish', "trip-{$trip->id}", $trip, $trip->lead, $text);
        });
    }

    public function reviewRequests(): void
    {
        $days = (int) $this->automations->config('review_request', 'days', 2);

        $this->oneByOne(Trip::query()->with(['customer', 'lead'])->where('status', TripStatus::Completed)->whereBetween('ends_on', [agency()->today()->subDays($days + 7), agency()->today()->subDays($days)])->whereDoesntHave('review')->get(), function (Trip $trip) {
            if ($trip->lead === null || $trip->lead->allowsAutomation('review_request')) {
                $this->once('review_request', "trip-{$trip->id}", $trip, $trip->customer->name, function () use ($trip) {
                    $this->reviews->request($trip);
                });
            }
        });
    }

    /** One automatic message about one thing. */
    private function write(string $key, string $dedupeKey, Model $subject, Lead $lead, string $text): void
    {
        $this->once($key, $dedupeKey, $subject, $lead->name, fn () => $this->reach($lead, $text));
    }

    /** @throws UserFacing when no channel takes the message */
    private function reach(Lead $lead, string $text): void
    {
        [$message, $reason] = $this->outbox->reach($lead, $text, ['starts_ladder' => false]);
        $message ?? throw new UserFacing($reason ?? 'The message could not be sent.');
    }

    /**
     * When there is no way to the traveller, the bell tells a person (see
     * NotificationCenter::unsent) and it is tried again the next day.
     */
    private function once(string $key, string $dedupeKey, Model $subject, string $name, Closure $work): void
    {
        $today = $dedupeKey.':'.agency()->today()->toDateString();
        if ($this->automations->whyFailed($key, $today) !== null) {
            return;
        }
        try {
            $this->automations->once($key, $dedupeKey, $work, $subject);
        } catch (UserFacing $e) {
            $this->automations->failed($key, $today, self::MESSAGES[$key]." {$name} could not go out. {$e->getMessage()}", $subject);
        }
    }

    /** One traveller with a problem must not hold up the ones after them. */
    private function oneByOne(Collection $things, Closure $work): void
    {
        foreach ($things as $thing) {
            try {
                $work($thing);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function closeOldAppointments(): void
    {
        Appointment::query()->where('status', 'proposed')->where('starts_at', '<', now())->update(['status' => 'cancelled']);
    }

    /** The raw events hold names and phone numbers. They only help to find a fault while it is fresh. */
    private function forgetWebhooks(): void
    {
        WebhookEvent::query()->where('created_at', '<', now()->subDays(self::KEEP_WEBHOOK_DAYS))->delete();
    }

    /** Only for an agency that gave us its mailbox, not just an address to send from. */
    private function readMail(): void
    {
        if (Integration::query()->linked()->where('provider', 'email')->whereNotNull('config->mailbox')->exists()) {
            ReadMail::dispatch(agency()->id);
        }
    }

    /** Twice an hour is soon enough for ads, and far below what Meta and Google allow. The rules also judge ads whose spend is typed in by hand. */
    private function lookAtAds(): void
    {
        if (agency()->allows('ads.automation') && ($this->ads->accounts()->isNotEmpty() || Campaign::query()->where('status', 'active')->exists()) && Cache::add('ads:'.agency()->id, true, now()->addMinutes(29))) {
            SyncAds::dispatch(agency()->id);
        }
    }

    /** One broken step must not stop the others. */
    private function each(array $steps): void
    {
        foreach ($steps as $step) {
            try {
                $step();
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
