<?php

namespace App\Services\Trips;

use App\Http\Present;
use App\Models\ItineraryVersion;
use App\Models\Message;
use App\Models\Trip;
use App\Models\User;
use App\Services\Payments\Ledger;

/**
 * Everything around a trip in one place, for the "Trip file" panel. A part is
 * null when this person's role may not open the page it comes from.
 */
class TripFolder
{
    public function __construct(private readonly Ledger $ledger) {}

    /** @return array{messages: ?array, money: ?array, itinerary: ?array, events: ?array} */
    public function open(Trip $trip, User $user): array
    {
        $sees = fn (string $page) => $user->accessLevel($page)->value >= 1;

        return [
            'messages' => $sees('inbox') ? $this->messages($trip) : null,
            'money' => $sees('payments') ? $this->money($trip) : null,
            'itinerary' => $sees('itineraries') ? $this->itinerary($trip) : null,
            'events' => $sees('leads') ? $this->events($trip) : null,
        ];
    }

    private function messages(Trip $trip): array
    {
        return Message::query()->with('user')->whereNot('status', 'draft')
            ->whereHas('conversation', fn ($q) => $trip->lead_id ? $q->where('lead_id', $trip->lead_id) : $q->where('customer_id', $trip->customer_id))
            ->latest('id')->limit(30)->get()->reverse()->values()->map(Present::message(...))->all();
    }

    private function money(Trip $trip): array
    {
        return $this->ledger->summary($trip) + [
            'invoices' => $trip->invoices()->get()->map(Present::invoice(...))->all(),
            'payments' => $trip->payments()->with(['invoice', 'recorder'])->get()->map(Present::payment(...))->all(),
        ];
    }

    private function itinerary(Trip $trip): array
    {
        $version = $trip->itinerary_version_id ? ItineraryVersion::query()->with('itinerary')->find($trip->itinerary_version_id) : null;

        return [
            'version' => $version ? Present::version($version) : null,
            'signed_at' => $trip->itinerary_signed_at, 'signed_by' => $trip->itinerary_signed_name,
            'days' => array_map(fn (array $day) => ['title' => $day['title'] ?? '', 'sub' => $day['sub'] ?? ''], array_slice($version?->content['days'] ?? [], 0, 40)),
        ];
    }

    private function events(Trip $trip): array
    {
        return $trip->lead ? $trip->lead->events()->with(['user', 'locker'])->latest('happened_at')->latest('id')->limit(40)->get()->map(Present::event(...))->all() : [];
    }
}
