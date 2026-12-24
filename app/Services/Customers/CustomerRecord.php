<?php

namespace App\Services\Customers;

use App\Enums\Page;
use App\Enums\TripStatus;
use App\Http\Present;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Outreach;
use App\Models\Payment;
use App\Models\Referral;
use App\Models\Review;
use App\Models\Trip;
use App\Models\User;
use App\Services\Payments\Ledger;
use App\Services\Trips\TripReadiness;
use Illuminate\Support\Collection;

/** One customer over all their trips. Each tab loads only what it shows. */
class CustomerRecord
{
    /** Tab => the page a person needs access to before they may open it. */
    public const TABS = ['trips' => null, 'payments' => 'payments', 'documents' => 'documents', 'messages' => 'inbox', 'preferences' => null, 'feedback' => 'feedback', 'timeline' => null];

    public function __construct(private readonly CustomerBook $book, private readonly Ledger $ledger, private readonly TripReadiness $readiness) {}

    public function header(Customer $customer, User $user): array
    {
        $lead = $customer->leads()->latest('id')->first();

        return [
            ...$customer->only(['id', 'name', 'email', 'phone', 'language', 'company', 'gstin', 'address', 'city', 'state', 'country', 'source', 'labels', 'notes', 'trips_count', 'spent', 'last_destination', 'referrals_count']),
            // Only for people who may change it.
            'pan' => $user->canOpen(Page::Customers, 2) ? $customer->pan : null,
            'preferences' => (object) $customer->preferences,
            'born_on' => $customer->born_on?->toDateString(), 'married_on' => $customer->married_on?->toDateString(),
            'last_back_on' => $customer->last_back_on?->toDateString(), 'next_trip_on' => $customer->next_trip_on?->toDateString(),
            'paused_at' => $customer->marketing_paused_at, 'pause_reason' => $customer->marketing_pause_reason,
            'segments' => $this->book->segmentsOf($customer), 'occasion' => $this->book->nextOccasion($customer), 'since' => $customer->created_at,
            'lead' => $lead ? Present::leadBrief($lead) : null,
        ];
    }

    public function counts(Customer $customer): array
    {
        return [
            'trips' => $customer->trips()->count(),
            'payments' => $customer->payments()->count(),
            'messages' => $customer->conversations()->count(),
            'feedback' => $customer->reviews()->whereNotNull('submitted_at')->count(),
        ];
    }

    public function tab(Customer $customer, string $tab, User $user): array
    {
        $page = self::TABS[$tab];
        if ($page !== null && ! $user->canOpen($page)) {
            return ['locked' => true];
        }

        return match ($tab) {
            'payments' => $this->payments($customer),
            'documents' => $this->documents($customer),
            'messages' => $this->messages($customer),
            'preferences' => $this->preferences($customer),
            'feedback' => $this->feedback($customer),
            'timeline' => $this->timeline($customer, $user),
            default => $this->trips($customer),
        };
    }

    private function trips(Customer $customer): array
    {
        return [
            'trips' => $this->tripsOf($customer)->load('owner')->map(fn (Trip $trip) => Present::trip($trip) + ['owner' => $trip->owner?->name, 'wants' => (object) $trip->wants, 'requests' => $trip->requests])->all(),
            'enquiries' => $customer->leads()->open()->latest('id')->get()->map(Present::leadBrief(...))->all(),
        ];
    }

    private function payments(Customer $customer): array
    {
        return ['trips' => $this->tripsOf($customer)->load(['invoices.payments', 'payments', 'ledgerEntries'])->map(fn (Trip $trip) => Present::trip($trip) + [
            'summary' => $this->ledger->summary($trip), 'invoices' => $trip->invoices->map(fn (Invoice $invoice) => Present::invoice($invoice))->all(),
        ])->all()];
    }

    private function documents(Customer $customer): array
    {
        return ['trips' => $this->tripsOf($customer)->where('status', '<>', TripStatus::Cancelled)->load(TripReadiness::WITH)->map(fn (Trip $trip) => Present::trip($trip) + [
            'ready' => array_intersect_key($this->readiness->for($trip), array_flip(['received', 'total', 'percent', 'state'])),
            'travellers' => $trip->travellers->map(fn ($person) => ['name' => $person->name, 'relation' => $person->relation, 'papers' => $person->documents->map(fn ($paper) => ['type' => $paper->type->label(), 'status' => $paper->status, 'expires_on' => $paper->expires_on?->toDateString()])->values()->all()])->all(),
        ])->values()->all()];
    }

    private function messages(Customer $customer): array
    {
        return ['chats' => $customer->conversations()->latest('last_message_at')->limit(6)->get()->map(fn (Conversation $chat) => Present::conversation($chat) + [
            'messages' => $chat->messages()->with('user')->latest('id')->limit(6)->get()->reverse()->map(Present::message(...))->values()->all(),
        ])->all()];
    }

    private function preferences(Customer $customer): array
    {
        $trips = $this->tripsOf($customer);
        $usual = fn (string $key) => $trips->map(fn (Trip $trip) => $trip->wants[$key] ?? null)->filter()->countBy()->sortDesc()->keys()->first();

        return [
            'usual' => array_filter(['Hotel' => $usual('hotel'), 'Meals' => $usual('meal'), 'Vehicle' => $usual('vehicle'), 'Travels as' => $trips->pluck('group_type')->filter()->countBy()->sortDesc()->keys()->first()]),
            'places' => $trips->pluck('destination')->unique()->values()->all(),
            'notes' => $customer->noteList()->with('user')->orderByDesc('is_pinned')->latest()->get()->map(Present::note(...))->all(),
        ];
    }

    private function feedback(Customer $customer): array
    {
        return [
            'reviews' => $customer->reviews()->with('trip')->whereNotNull('submitted_at')->latest('submitted_at')->get()->map(fn (Review $review) => Present::review($review) + ['trip' => $review->trip->title])->all(),
            'referrals' => $customer->referrals()->with('lead')->latest('id')->get()->map(fn (Referral $referral) => $referral->only(['id', 'name', 'status']) + ['at' => $referral->created_at, 'lead_id' => $referral->lead_id])->all(),
        ];
    }

    private function timeline(Customer $customer, User $user): array
    {
        $day = fn (Trip $trip, string $column) => agency()->localTime($trip->{$column}->toDateString().' 09:00');
        $trips = $this->tripsOf($customer);
        $events = collect([
            ...$customer->leads()->latest('id')->limit(30)->get()->map(fn (Lead $lead) => ['at' => $lead->created_at, 'icon' => 'user-plus', 'text' => 'Asked about '.($lead->destination ?? 'a trip'), 'sub' => $lead->source]),
            ...$trips->map(fn (Trip $trip) => ['at' => $trip->created_at, 'icon' => 'briefcase', 'text' => "Booked {$trip->title}", 'sub' => $trip->ref]),
            ...$trips->filter(fn (Trip $trip) => $trip->status === TripStatus::Completed)->map(fn (Trip $trip) => ['at' => $day($trip, 'ends_on'), 'icon' => 'plane', 'text' => "Came home from {$trip->title}", 'sub' => null]),
            ...$trips->whereNotNull('cancelled_at')->map(fn (Trip $trip) => ['at' => $trip->cancelled_at, 'icon' => 'circle-x', 'text' => "Cancelled {$trip->title}", 'sub' => $trip->cancel_reason]),
            ...($user->canOpen('payments') ? $customer->payments()->with('invoice')->latest('paid_at')->limit(60)->get()->map(fn (Payment $payment) => ['at' => $payment->paid_at, 'icon' => 'coin', 'text' => 'Paid '.agency()->money($payment->amount, $payment->currency), 'sub' => $payment->invoice->title]) : []),
            ...$customer->reviews()->whereNotNull('submitted_at')->get()->map(fn (Review $review) => ['at' => $review->submitted_at, 'icon' => 'star', 'text' => "Gave {$review->rating} of 5 stars", 'sub' => $review->body]),
            ...$customer->outreach()->where('status', 'sent')->latest('id')->limit(40)->get()->map(fn (Outreach $sent) => ['at' => $sent->sent_at ?? $sent->created_at, 'icon' => 'gift', 'text' => 'We wrote to them', 'sub' => $sent->body]),
        ]);

        return ['events' => $events->sortByDesc('at')->values()->take(120)->all()];
    }

    /** @return Collection<int, Trip> */
    private function tripsOf(Customer $customer): Collection
    {
        return $customer->trips()->latest('starts_on')->get();
    }
}
