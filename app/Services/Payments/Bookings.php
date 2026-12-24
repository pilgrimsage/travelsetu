<?php

namespace App\Services\Payments;

use App\Enums\InvoiceStatus;
use App\Enums\LeadStatus;
use App\Enums\TripItemKind;
use App\Enums\TripStatus;
use App\Exceptions\UserFacing;
use App\Models\Invoice;
use App\Models\ItineraryVersion;
use App\Models\Lead;
use App\Models\Trip;
use App\Models\User;
use App\Services\Automation\Automations;
use App\Services\Leads\FollowUpLadder;
use App\Services\Leads\LeadTimeline;
use App\Services\Trips\Destinations;
use App\Support\Money;
use App\Support\Sequence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Turns a "yes" into a trip: the trip itself, its suppliers, the advance and
 * balance invoices, and the payment link. The trip joins Bookings when the
 * advance is paid (see Cashier).
 */
class Bookings
{
    public function __construct(
        private readonly Invoices $invoices,
        private readonly Tax $tax,
        private readonly Destinations $destinations,
        private readonly FollowUpLadder $ladder,
        private readonly LeadTimeline $timeline,
        private readonly Automations $automations,
        private readonly Tcs $tcs,
    ) {}

    /** Values to start the confirm form with. */
    public function proposal(Lead $lead): array
    {
        $version = $this->versionFor($lead);
        $quote = $version?->total ?? $lead->quoted_amount ?? 0;
        $total = $this->tax->payable((float) $quote);
        $starts = $lead->travel_date;
        $nights = $version?->itinerary->nights ?? $lead->nights ?? 1;

        return [
            'itinerary_version_id' => $version?->id,
            'title' => $version?->itinerary->title ?? $lead->destination,
            'starts_on' => $starts?->toDateString(),
            'nights' => $nights,
            'adults' => $version?->adults ?? $lead->adults ?? 1,
            'children' => $version?->children ?? $lead->children,
            'total' => $total,
            'advance' => $starts ? $this->defaultAdvance($total, $starts->toImmutable()) : Money::percent($total, agency()->setting('payments.advance_percent'), whole: true),
            'balance_due_on' => $starts ? $this->balanceDueOn($starts->toImmutable())->toDateString() : null,
            'tcs' => $this->tcs->offer($lead->destination ?? $version?->itinerary->title, $lead->customer),
        ];
    }

    /**
     * @param  array{title: string, starts_on: string, nights: int, adults: int, children?: int, total: float, advance: float, balance_due_on?: ?string, itinerary_version_id?: ?int, send_link?: bool, collect_tcs?: bool, tcs_note?: ?string, pan?: ?string}  $data
     */
    public function confirm(Lead $lead, array $data, ?User $by = null): Trip
    {
        if ($lead->trips()->where('status', '<>', TripStatus::Cancelled)->exists()) {
            throw new UserFacing('This lead already has a booking.');
        }
        if ($lead->status->isClosed()) {
            throw new UserFacing('Open the lead again before you confirm a booking.');
        }
        $total = Money::round($data['total']);
        $advance = Money::round($data['advance']);
        if ($advance <= 0 || $advance > $total) {
            throw new UserFacing('The advance must be more than zero and not more than the total.');
        }

        $trip = DB::transaction(function () use ($lead, $data, $by, $total, $advance) {
            $version = isset($data['itinerary_version_id'])
                ? ItineraryVersion::query()->with('itinerary')->findOrFail($data['itinerary_version_id'])
                : $this->versionFor($lead);
            $starts = CarbonImmutable::parse($data['starts_on']);
            $type = $this->destinations->typeOf($lead->destination ?? $data['title']);
            // Nobody has to remember it: a trip abroad has TCS until a person leaves it off.
            $collectsTcs = $this->tcs->isOn() && ($data['collect_tcs'] ?? $type !== 'domestic');
            if ($collectsTcs && isset($data['pan'])) {
                $lead->customer->update(['pan' => $data['pan']]);
            }

            $trip = Trip::query()->create([
                'ref' => Sequence::reference('trip', 'TR'),
                'lead_id' => $lead->id,
                'customer_id' => $lead->customer_id,
                'itinerary_version_id' => $version?->id,
                'owner_id' => $lead->assigned_to ?? $by?->id,
                'title' => $data['title'],
                'destination' => $lead->destination ?? $data['title'],
                'destination_type' => $type,
                'starts_on' => $starts,
                'ends_on' => $starts->addDays((int) $data['nights']),
                'adults' => (int) $data['adults'],
                'children' => (int) ($data['children'] ?? 0),
                'group_type' => $lead->trip_type,
                'total' => $total,
                'currency' => $version?->currency ?? agency()->currency,
                'wants' => array_filter([
                    'hotel' => $version?->content['trip']['hotel'] ?? $lead->hotel_category,
                    'vehicle' => $version?->content['trip']['vehicle'] ?? null,
                    'budget' => $lead->value() ? agency()->money($lead->value()).' in total' : null,
                ]),
                'requests' => $lead->requests,
                'document_rules' => $this->destinations->rulesFor($type),
                'collects_tcs' => $collectsTcs,
                'tcs_note' => $collectsTcs ? null : ($data['tcs_note'] ?? null),
            ]);

            $trip->travellers()->create(['name' => $lead->name, 'relation' => 'Lead traveller', 'phone' => $lead->phone, 'is_lead' => true]);
            $this->addSuppliers($trip, $version, $type);

            $this->invoices->make($trip, $advance === $total ? 'full' : 'advance', $advance, agency()->today()->addDays(2)->min($starts), $by);
            if ($advance < $total) {
                $due = isset($data['balance_due_on']) ? CarbonImmutable::parse($data['balance_due_on']) : $this->balanceDueOn($starts);
                $this->invoices->make($trip, 'balance', Money::subtract($total, $advance), $due, $by);
            }

            $lead->fill([
                'confirmed_at' => now(), 'status' => LeadStatus::Negotiating, 'quoted_amount' => $total, 'travel_date' => $starts,
                'needs_human' => false, 'needs_human_reason' => null, 'package_name' => $data['title'],
                'ai_suggestion' => 'Booking confirmed. Waiting for the advance.',
            ])->save();
            $this->ladder->stop($lead, 'The traveller confirmed');
            $this->timeline->add($lead, 'agreed', 'Booking confirmed', "{$trip->title}, ".agency()->money($total, $trip->currency).', advance '.agency()->money($advance, $trip->currency).'.', $trip, agreed: true);

            return $trip;
        });

        if (($data['send_link'] ?? true) && $this->automations->isOn('advance_link') && $lead->allowsAutomation('advance_link')) {
            $this->sendLink($trip->invoices()->oldest('id')->first(), $lead, $by);
        }

        return $trip;
    }

    private function sendLink(Invoice $invoice, Lead $lead, ?User $by): void
    {
        try {
            $this->invoices->send($invoice, by: $by);
            $this->automations->count('advance_link');
        } catch (UserFacing $e) {
            // The booking stands, and somebody can hand over the link another way.
            $this->invoices->open($invoice);
            $this->automations->failed('advance_link', "invoice-{$invoice->id}", "The payment link for {$lead->name} could not go out. {$e->getMessage()}", $lead);
        }
    }

    /** Stop a trip. Money already received stays on record. */
    public function cancel(Trip $trip, string $reason, ?User $by = null): void
    {
        DB::transaction(function () use ($trip, $reason, $by) {
            $trip->update(['status' => TripStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => $reason]);
            $trip->invoices()->where('status', '<>', InvoiceStatus::Paid)->get()->each(fn (Invoice $invoice) => $this->invoices->cancel($invoice));
            $trip->items()->whereIn('status', ['pending', 'requested'])->update(['status' => 'cancelled']);

            if ($lead = $trip->lead) {
                $lead->fill(['status' => LeadStatus::Lost, 'lost_at' => now(), 'lost_reason' => 'Booking cancelled', 'confirmed_at' => null, 'won_at' => null, 'booked_amount' => null])->save();
                $this->timeline->add($lead, 'trip', 'Booking cancelled', $reason, $trip, userId: $by?->id);
            }
        });
    }

    private function versionFor(Lead $lead): ?ItineraryVersion
    {
        return ItineraryVersion::query()->with('itinerary')
            ->whereHas('itinerary', fn ($q) => $q->where('lead_id', $lead->id))
            ->whereIn('status', ['approved', 'sent'])
            ->orderByRaw("status = 'approved' desc")->latest('id')->first();
    }

    /** Close to departure there is no time for two payments, so ask for all of it. */
    private function defaultAdvance(float $total, CarbonImmutable $starts): float
    {
        return $starts->subDays((int) agency()->setting('payments.balance_due_days'))->lte(agency()->today())
            ? $total
            : Money::percent($total, agency()->setting('payments.advance_percent'), whole: true);
    }

    private function balanceDueOn(CarbonImmutable $starts): CarbonImmutable
    {
        return $starts->subDays((int) agency()->setting('payments.balance_due_days'))->max(agency()->today()->addDay());
    }

    /** One line per hotel, plus the car and the permit, all waiting to be booked. */
    private function addSuppliers(Trip $trip, ?ItineraryVersion $version, string $type): void
    {
        $sort = 0;
        $date = $trip->starts_on->toImmutable();
        $category = $version?->content['trip']['hotel'] ?? null;

        foreach ($version?->content['hotels'] ?? [] as $hotel) {
            $nights = max(1, (int) ($hotel['nights'] ?? 1));
            $options = $hotel['options'] ?? [];
            $name = $options[$category] ?? (reset($options) ?: 'Hotel');
            $trip->items()->create(['kind' => TripItemKind::Hotel, 'name' => mb_substr("{$hotel['town']}: {$name}", 0, 250), 'sort' => $sort++, 'details' => [
                'location' => $hotel['town'], 'check_in' => $date->toDateString(), 'check_out' => $date->addDays($nights)->toDateString(),
                'rooms' => (int) ceil(max(1, $trip->adults) / 2), 'category' => $category,
            ]]);
            $date = $date->addDays($nights);
        }

        $trip->items()->create(['kind' => TripItemKind::Transport, 'name' => $version?->content['trip']['vehicle'] ?? 'Vehicle', 'sort' => $sort++, 'details' => array_filter([
            'pickup' => $version?->content['trip']['pickup'] ?? $trip->lead?->pickup, 'drop' => $version?->content['trip']['drop'] ?? $trip->lead?->drop_off,
            'date' => $trip->starts_on->toDateString(), 'days' => $trip->nights() + 1,
        ])]);

        if ($type === 'permit') {
            $trip->items()->create(['kind' => TripItemKind::Permit, 'name' => 'Entry permit', 'sort' => $sort, 'details' => [
                'country' => $trip->destination, 'people' => $trip->people(), 'valid_from' => $trip->starts_on->toDateString(), 'valid_till' => $trip->ends_on->toDateString(),
            ]]);
        }
    }
}
