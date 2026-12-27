<?php

namespace App\Services\Calendar;

use App\Exceptions\UserFacing;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Knows when the agency is free for a call: working days and hours, lunch,
 * closed dates, slot length, the gap between calls and existing appointments.
 */
class SlotFinder
{
    /**
     * Free slots, soonest first, in the agency's own time.
     *
     * @return Collection<int, CarbonImmutable>
     */
    public function free(int $limit = 3, ?CarbonImmutable $from = null, ?int $userId = null, bool $spread = false): Collection
    {
        [$earliest, $last] = $this->window();
        $from = $from !== null && $from->gt($earliest) ? $from->setTimezone(agency()->timezone) : $earliest;
        $taken = $this->taken($from, $last, $userId);

        $slots = collect();
        for ($day = $from->startOfDay(); $day->lte($last) && $slots->count() < $limit; $day = $day->addDay()) {
            foreach ($this->slotsOn($day) as $slot) {
                if ($slot->lt($from) || $this->clashes($slot, $taken)) {
                    continue;
                }
                $slots->push($slot);
                if ($slots->count() >= $limit || $spread) {
                    break;
                }
            }
        }

        return $slots;
    }

    /**
     * Every slot of one day with whether it is free, for the calendar.
     *
     * @return array<int, array{time: string, at: string, free: bool}>
     */
    public function day(CarbonImmutable $day): array
    {
        $day = $day->setTimezone(agency()->timezone)->startOfDay();
        $taken = $this->taken($day, $day->endOfDay(), null);
        $now = agency()->now();

        return array_map(fn (CarbonImmutable $slot) => [
            'time' => $slot->format('g:i A'),
            'at' => $slot->toIso8601String(),
            'free' => $slot->gt($now) && ! $this->clashes($slot, $taken),
        ], $this->slotsOn($day));
    }

    /**
     * Days a traveller can still book, soonest first.
     *
     * @return array<int, string> dates such as 2027-01-04
     */
    public function openDays(int $limit): array
    {
        [$from, $last] = $this->window();
        $taken = $this->taken($from, $last, null);
        $days = [];
        for ($day = $from->startOfDay(); $day->lte($last) && count($days) < $limit; $day = $day->addDay()) {
            if (collect($this->slotsOn($day))->contains(fn (CarbonImmutable $slot) => $slot->gte($from) && ! $this->clashes($slot, $taken))) {
                $days[] = $day->toDateString();
            }
        }

        return $days;
    }

    /**
     * The free times of one day that a traveller may pick.
     *
     * @return array<int, array{time: string, at: string}>
     */
    public function offer(CarbonImmutable $day): array
    {
        [$from, $last] = $this->window();
        $day = $day->setTimezone(agency()->timezone)->startOfDay();
        if ($day->gt($last)) {
            return [];
        }
        $taken = $this->taken($day, $day->endOfDay(), null);

        return collect($this->slotsOn($day))->filter(fn (CarbonImmutable $slot) => $slot->gte($from) && ! $this->clashes($slot, $taken))
            ->map(fn (CarbonImmutable $slot) => ['time' => $slot->format('g:i A'), 'at' => $slot->toIso8601String()])->values()->all();
    }

    /** Travellers may only pick a time we showed them. */
    public function mustBeOnOffer(CarbonImmutable $at): void
    {
        if (! collect($this->offer($at))->contains(fn (array $slot) => CarbonImmutable::parse($slot['at'])->equalTo($at))) {
            throw new UserFacing('That time was just taken. Pick another one.');
        }
    }

    public function isOpen(CarbonImmutable $moment): bool
    {
        $local = $moment->setTimezone(agency()->timezone);

        return collect($this->slotsOn($local->startOfDay()))->contains(fn (CarbonImmutable $slot) => $slot->equalTo($local));
    }

    /** Is this a working day with at least one slot? */
    public function worksOn(CarbonImmutable $day): bool
    {
        return $this->slotsOn(CarbonImmutable::parse($day->toDateString(), agency()->timezone)) !== [];
    }

    /** Create an appointment, refusing a slot somebody else already holds. */
    public function book(CarbonImmutable $startsAt, array $attributes): Appointment
    {
        return $this->hold($startsAt, $attributes['user_id'] ?? null, null, fn (array $times) => Appointment::query()->create($times + $attributes));
    }

    public function move(Appointment $appointment, CarbonImmutable $startsAt): Appointment
    {
        // The reminders start again for the new time.
        return $this->hold($startsAt, $appointment->user_id, $appointment->id, fn (array $times) => tap($appointment)->update($times + ['reminders' => []]));
    }

    private function hold(CarbonImmutable $startsAt, ?int $userId, ?int $except, Closure $save): Appointment
    {
        return DB::transaction(function () use ($startsAt, $userId, $except, $save) {
            // One booking at a time for each agency, so two people can't take the same slot.
            DB::table('agencies')->where('id', agency()->id)->lockForUpdate()->firstOrFail();

            $startsAt = $startsAt->utc();
            $endsAt = $startsAt->addMinutes((int) agency()->setting('booking.slot_minutes'));
            $clash = Appointment::query()->holding()->where('starts_at', '<', $endsAt)->where('ends_at', '>', $startsAt)
                ->when($except, fn ($q) => $q->whereKeyNot($except))
                ->when($userId, fn ($q) => $q->where(fn ($q) => $q->where('user_id', $userId)->orWhereNull('user_id')))
                ->exists();

            if ($clash) {
                throw new UserFacing('That time was just taken. Pick another slot.');
            }

            return $save(['starts_at' => $startsAt, 'ends_at' => $endsAt]);
        });
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} the soonest and the last moment a call can be booked for */
    private function window(): array
    {
        $rules = agency()->setting('booking');

        return [agency()->now()->addHours((int) $rules['earliest_hours']), agency()->now()->addDays((int) $rules['latest_days'])->endOfDay()];
    }

    /** @return array<int, CarbonImmutable> */
    private function slotsOn(CarbonImmutable $day): array
    {
        $rules = agency()->setting('booking');

        if (! in_array($day->dayOfWeek, $rules['working_days'], true) || in_array($day->toDateString(), $rules['closed_dates'], true)) {
            return [];
        }

        $at = fn (string $time) => $day->setTimeFromTimeString($time);
        $close = $at($rules['closes_at']);
        $step = (int) $rules['slot_minutes'] + (int) $rules['gap_minutes'];
        [$lunchFrom, $lunchTo] = [$at($rules['lunch_from'] ?: '00:00'), $at($rules['lunch_to'] ?: '00:00')];

        $slots = [];
        for ($slot = $at($rules['opens_at']); $slot->addMinutes((int) $rules['slot_minutes'])->lte($close); $slot = $slot->addMinutes(max(5, $step))) {
            $end = $slot->addMinutes((int) $rules['slot_minutes']);
            if ($slot->lt($lunchTo) && $end->gt($lunchFrom)) {
                $slot = $lunchTo->subMinutes(max(5, $step));

                continue;
            }
            $slots[] = $slot;
        }

        return $slots;
    }

    private function taken(CarbonImmutable $from, CarbonImmutable $to, ?int $userId): Collection
    {
        return Appointment::query()->holding()
            ->where('ends_at', '>', $from->utc())->where('starts_at', '<', $to->utc())
            ->when($userId, fn ($q) => $q->where(fn ($q) => $q->where('user_id', $userId)->orWhereNull('user_id')))
            ->get(['starts_at', 'ends_at']);
    }

    private function clashes(CarbonImmutable $slot, Collection $taken): bool
    {
        $end = $slot->addMinutes((int) agency()->setting('booking.slot_minutes'));

        return $taken->contains(fn (Appointment $a) => $a->starts_at->lt($end) && $a->ends_at->gt($slot));
    }
}
