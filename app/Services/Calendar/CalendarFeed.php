<?php

namespace App\Services\Calendar;

use App\Enums\TripItemKind;
use App\Models\Appointment;
use App\Models\CalendarEvent;
use App\Models\Call;
use App\Models\FollowUp;
use App\Models\Invoice;
use App\Models\Task;
use App\Models\Trip;
use App\Models\TripItem;
use App\Models\User;
use App\Services\Payments\Invoices;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * One calendar made from everything that has a date. Nothing is copied: a
 * trip moves on the calendar the moment its dates change.
 *
 * Each entry: {id, type, title, text, date, until, time, tone, amount, people, url}
 */
class CalendarFeed
{
    public const TYPES = [
        'trip' => 'Trips', 'customers' => 'Customers', 'enquiries' => 'Enquiries', 'employees' => 'Team',
        'payments' => 'Payments', 'hotels' => 'Hotels', 'transport' => 'Transport', 'tasks' => 'Tasks',
    ];

    public function __construct(private readonly Invoices $invoices) {}

    /**
     * Entries between two local dates. People only see the types they have
     * the page for: no payment dates without the Payments page.
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to, User $user): Collection
    {
        $can = fn (string $page) => $user->accessLevel($page)->value > 0;
        [$start, $end] = [agency()->localTime($from->toDateString().' 00:00'), agency()->localTime($to->toDateString().' 23:59:59')];

        return collect()
            ->concat($can('bookings') ? $this->trips($from, $to) : [])
            ->concat($can('bookings') ? $this->supplierDates($from, $to) : [])
            ->concat($can('payments') ? $this->payments($from, $to) : [])
            ->concat($can('leads') ? $this->followUps($start, $end) : [])
            ->concat($can('calls') ? $this->calls($start, $end) : [])
            ->concat($this->appointments($start, $end))
            ->concat($this->tasks($start, $end, $user))
            ->concat($this->added($start, $end))
            ->sortBy(fn (array $e) => $e['date'].($e['time_sort'] ?? '99'))->values();
    }

    /** The six tiles above the calendar, for the dates on screen. */
    public function tiles(Collection $entries, CarbonImmutable $from, CarbonImmutable $to): array
    {
        [$first, $last] = [$from->toDateString(), $to->toDateString()];
        $trips = $entries->where('type', 'trip')->unique('trip_id');

        return [
            'trips' => $trips->count(),
            'guests' => (int) $trips->sum('people'),
            'follow_ups' => $entries->where('type', 'enquiries')->count(),
            'departures' => $trips->filter(fn ($e) => $e['date'] >= $first && $e['date'] <= $last)->count(),
            'arrivals' => $trips->filter(fn ($e) => $e['until'] >= $first && $e['until'] <= $last)->count(),
            'payments' => $entries->where('type', 'payments')->count(),
        ];
    }

    private function trips(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Trip::query()->booked()->with('customer:id,name')->withCount(['items as open_items' => fn ($q) => $q->whereIn('status', ['pending', 'requested'])])
            ->where('starts_on', '<=', $to->toDateString())->where('ends_on', '>=', $from->toDateString())->get()
            ->map(fn (Trip $trip) => $this->entry("trip-{$trip->id}", 'trip', $trip->customer->name, $trip->title, $trip->starts_on, [
                'until' => $trip->ends_on->toDateString(), 'people' => $trip->people(), 'trip_id' => $trip->id,
                'tone' => $trip->open_items > 0 ? 'amber' : 'green', 'url' => route('bookings.show', $trip->id, false),
                'note' => $trip->open_items > 0 ? $trip->open_items.' supplier '.($trip->open_items === 1 ? 'item is' : 'items are').' not confirmed' : 'All suppliers are confirmed',
            ]));
    }

    private function supplierDates(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return TripItem::query()->with('trip.customer:id,name')->where('status', '<>', 'cancelled')
            ->whereIn('kind', [TripItemKind::Hotel->value, TripItemKind::Transport->value, TripItemKind::Train->value, TripItemKind::Flight->value])
            ->whereHas('trip', fn ($q) => $q->booked()->where('starts_on', '<=', $to->addDays(3)->toDateString())->where('ends_on', '>=', $from->subDays(3)->toDateString()))->get()
            ->map(function (TripItem $item) use ($from, $to) {
                $on = $item->happensOn();
                if ($on === null || $on->toDateString() < $from->toDateString() || $on->toDateString() > $to->toDateString()) {
                    return null;
                }
                $isHotel = $item->kind === TripItemKind::Hotel;

                return $this->entry("item-{$item->id}", $isHotel ? 'hotels' : 'transport', ($isHotel ? 'Check-in: ' : $item->kind->label().': ').$item->name, $item->trip->customer->name, $on, [
                    'trip_id' => $item->trip_id, 'tone' => $item->isConfirmed() ? 'green' : 'amber', 'note' => $item->isConfirmed() ? 'Booked' : 'Not confirmed yet', 'url' => route('bookings.show', $item->trip_id, false),
                ] + ($item->kind === TripItemKind::Flight ? $this->clock($on) : []));
            })->filter();
    }

    private function payments(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Invoice::query()->unpaid()->with(['customer:id,name', 'payments'])->whereBetween('due_on', [$from->toDateString(), $to->toDateString()])->get()
            ->map(fn (Invoice $invoice) => $this->entry("invoice-{$invoice->id}", 'payments', $invoice->customer?->name ?? $invoice->number, "{$invoice->title}, {$invoice->number}", $invoice->due_on, [
                'amount' => $this->invoices->remaining($invoice), 'trip_id' => $invoice->trip_id, 'tone' => $invoice->isOverdue() ? 'red' : 'amber',
                'url' => $invoice->trip_id ? route('payments.show', $invoice->trip_id, false) : null,
            ]));
    }

    private function followUps(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return FollowUp::query()->where('status', 'pending')->whereBetween('due_at', [$start, $end])->whereHas('lead', fn ($q) => $q->open())->with('lead:id,name,destination')->get()
            ->map(fn (FollowUp $f) => $this->at("follow-{$f->id}", 'enquiries', "Follow up {$f->lead->name}", $f->lead->destination ?? 'Destination not given yet', $f->due_at, [
                'tone' => $f->due_at->isPast() ? 'red' : 'coral', 'note' => $f->mode === 'manual' ? 'A person should call' : 'Goes out on its own', 'url' => route('leads.show', $f->lead_id, false),
            ]));
    }

    private function calls(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return Call::query()->where('status', 'scheduled')->whereBetween('scheduled_for', [$start, $end])->with(['lead:id,name', 'user:id,name'])->get()
            ->map(fn (Call $call) => $this->at("call-{$call->id}", 'enquiries', 'Call '.($call->lead?->name ?? 'customer'), $call->next_step ?? 'Planned call', $call->scheduled_for, [
                'tone' => 'purple', 'note' => $call->by === 'ai' ? 'AI calls' : ($call->user?->name ?? 'A team member').' calls', 'url' => route('calls.show', $call->id, false),
            ]));
    }

    private function appointments(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return Appointment::query()->where('status', '<>', 'cancelled')->whereBetween('starts_at', [$start, $end])->with(['lead:id,name', 'customer:id,name', 'host:id,name'])->get()
            ->map(fn (Appointment $a) => $this->at("appointment-{$a->id}", 'customers', $a->lead?->name ?? $a->customer?->name ?? $a->title, $a->title, $a->starts_at, [
                'appointment_id' => $a->id, 'tone' => $a->status === 'confirmed' ? 'green' : 'amber', 'status' => $a->status, 'note' => $a->kindLabel().($a->host ? ' with '.$a->host->name : ''),
                'minutes' => (int) $a->starts_at->diffInMinutes($a->ends_at), 'url' => $a->lead_id ? route('leads.show', $a->lead_id, false) : null, 'link' => $a->meeting_link, 'by_ai' => $a->by_ai,
            ]));
    }

    private function tasks(CarbonImmutable $start, CarbonImmutable $end, User $user): Collection
    {
        return Task::query()->pending()->visibleTo($user)->whereBetween('due_at', [$start, $end])->with('assignee:id,name')->get()
            ->map(fn (Task $task) => $this->at("task-{$task->id}", 'tasks', $task->title, $task->assignee?->name ?? 'Nobody yet', $task->due_at, [
                'task_id' => $task->id, 'trip_id' => $task->trip_id, 'tone' => $task->due_at->isPast() ? 'red' : 'purple', 'note' => $task->note,
                'url' => $task->lead_id ? route('leads.show', $task->lead_id, false) : ($task->trip_id ? route('bookings.show', $task->trip_id, false) : null),
            ]));
    }

    private function added(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return CalendarEvent::query()->with(['trip.customer:id,name', 'user:id,name'])->where('starts_at', '<=', $end)->whereRaw('coalesce(ends_at, starts_at) >= ?', [$start])->get()
            ->map(function (CalendarEvent $event) {
                $local = $event->starts_at->setTimezone(agency()->timezone);

                return $this->entry("event-{$event->id}", $event->type, $event->title, $event->description ?: ($event->trip?->customer?->name ?? $event->user?->name ?? 'Added by hand'), $local, [
                    'event_id' => $event->id, 'trip_id' => $event->trip_id, 'until' => ($event->ends_at ?? $event->starts_at)->setTimezone(agency()->timezone)->toDateString(), 'tone' => 'blue',
                    'url' => $event->trip_id ? route('bookings.show', $event->trip_id, false) : null,
                ] + ($event->all_day ? [] : $this->clock($local)));
            });
    }

    private function at(string $id, string $type, string $title, ?string $text, CarbonImmutable $at, array $more): array
    {
        $local = $at->setTimezone(agency()->timezone);

        return $this->entry($id, $type, $title, $text, $local, $more + $this->clock($local));
    }

    private function clock(CarbonImmutable $local): array
    {
        return ['time' => $local->format('g:i A'), 'time_sort' => $local->format('H:i')];
    }

    private function entry(string $id, string $type, string $title, ?string $text, CarbonImmutable $date, array $more): array
    {
        return $more + ['id' => $id, 'type' => $type, 'title' => $title, 'text' => $text, 'date' => $date->toDateString(), 'until' => $date->toDateString(), 'time' => null, 'tone' => 'blue', 'url' => null, 'note' => null];
    }
}
