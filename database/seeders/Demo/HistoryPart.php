<?php

namespace Database\Seeders\Demo;

use App\Enums\LeadStatus;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Review;
use App\Models\Trip;
use App\Models\User;
use App\Services\Leads\LeadIntake;
use App\Services\Payments\Bookings;
use App\Services\Payments\Cashier;
use App\Services\Payments\Invoices;
use App\Services\Trips\TripReadiness;
use Carbon\CarbonImmutable;

/**
 * Two years of finished trips and a few months of older enquiries, so the
 * reports, the customer segments and the charts have something to show.
 */
class HistoryPart
{
    /** name, destination, nights, adults, children, total, days since it ended, rating (0: none given) */
    private const TRIPS = [
        ['Vikram Mehta', 'Bali', 5, 2, 0, 198000, 190, 5], ['Vikram Mehta', 'Kashmir', 6, 2, 0, 124000, 520, 5],
        ['Meera Joshi', 'Andaman', 5, 2, 1, 142000, 240, 5], ['Meera Joshi', 'Bhutan', 4, 2, 1, 131000, 610, 4],
        ['Ananya Sen', 'Bhutan', 5, 2, 0, 112000, 26, 5], ['Suresh Pillai', 'Kerala', 4, 2, 2, 96000, 41, 4],
        ['Nisha Agarwal', 'Bali', 6, 2, 0, 176000, 63, 5], ['Harish Rao', 'Dubai', 4, 3, 0, 214000, 2, 0],
        ['Pooja Chatterjee', 'Sikkim', 5, 4, 1, 118000, 97, 4], ['Aditya Kulkarni', 'Bhutan', 6, 2, 0, 129000, 121, 5],
        ['Fatima Sheikh', 'Kashmir', 5, 2, 2, 134000, 139, 2], ['Gautam Bhatia', 'Thailand', 6, 2, 0, 168000, 156, 4],
        ['Shalini Desai', 'Manali', 4, 4, 0, 72000, 17, 0], ['Joseph Mathew', 'Bhutan', 5, 6, 0, 324000, 205, 5],
        ['Kavya Reddy', 'Andaman', 4, 2, 0, 88000, 262, 4], ['Rohan Kapoor', 'Vietnam', 7, 2, 0, 212000, 301, 5],
        ['Ishita Bose', 'Bhutan', 4, 2, 0, 98000, 338, 0], ['Manish Tiwari', 'Ladakh', 6, 4, 0, 184000, 366, 5],
        ['Leela Krishnan', 'Kerala', 5, 2, 1, 104000, 392, 4], ['Arvind Shetty', 'Dubai', 5, 2, 2, 268000, 418, 0],
        ['Tanvi Shah', 'Bali', 5, 2, 0, 162000, 455, 5], ['Debashish Roy', 'Bhutan', 5, 2, 0, 109000, 548, 4],
        ['Nandini Verma', 'Goa', 3, 2, 0, 41000, 571, 0], ['Prakash Jain', 'Singapore', 5, 2, 2, 296000, 640, 4],
    ];

    /** Finished trips that began with an ad. */
    private const FROM_ADS = ['Suresh Pillai' => 'Kerala low season', 'Ananya Sen' => 'Bhutan, Kolkata 25 to 45', 'Nisha Agarwal' => 'Honeymoon reels, retargeting'];

    private const PEOPLE = [
        'Ashok Menon', 'Bina Thomas', 'Chirag Patel', 'Divya Nambiar', 'Eshan Grover', 'Farida Khan', 'Gopal Saxena', 'Hema Subramaniam', 'Inder Sodhi', 'Jaya Prasad',
        'Kiran Bedekar', 'Lata Mishra', 'Mohan Das', 'Naina Kapoor', 'Omkar Joshi', 'Payal Gupta', 'Qadir Ansari', 'Rekha Iyer', 'Sameer Khanna', 'Trisha Dutta',
        'Usha Pandey', 'Varun Malhotra', 'Wasim Akhtar', 'Yamini Rao', 'Zubin Irani', 'Aarti Bhosale', 'Bharat Sinha', 'Charu Verma', 'Dinesh Naik', 'Ela Banerjee',
        'Firoz Contractor', 'Geeta Lal', 'Hitesh Modi', 'Ila Chowdhury', 'Jatin Arora', 'Kusum Sharma', 'Lokesh Yadav', 'Mitali Ghosh', 'Nikhil Bansal', 'Oindrila Pal',
        'Pankaj Goel', 'Ruchi Soni', 'Sudhir Nair', 'Tulsi Ram', 'Uday Deshmukh', 'Vidya Pai',
    ];

    private int $phone = 40000;

    /** @var array<int, Campaign>|null */
    private ?array $campaigns = null;

    public function __construct(
        private readonly LeadIntake $intake,
        private readonly Bookings $bookings,
        private readonly Cashier $cashier,
        private readonly Invoices $invoices,
    ) {}

    public function run(DemoData $data, User $owner): void
    {
        foreach (collect(self::TRIPS)->sortByDesc(6) as $row) {
            $this->pastTrip($data, $row);
        }
        foreach (self::PEOPLE as $i => $name) {
            $this->oldEnquiry($data, $name, $i);
        }
    }

    private function pastTrip(DemoData $data, array $row): void
    {
        [$name, $place, $nights, $adults, $children, $total, $endedAgo, $rating] = $row;
        $starts = -$endedAgo - $nights;
        $asked = $starts - mt_rand(35, 60);
        $agent = $data->team[['maya', 'arjun', 'sara'][mt_rand(0, 2)]];
        $ad = isset(self::FROM_ADS[$name]) ? Campaign::query()->firstWhere('name', self::FROM_ADS[$name]) : null;
        $channel = ['whatsapp', 'instagram', 'facebook', 'email'][mt_rand(0, 3)];

        $lead = $data->travel($data->at($asked, '11:20'), fn () => $this->intake->capture($this->person($name, $data) + [
            'channel' => $ad->platform ?? $channel, 'campaign_id' => $ad?->id, 'source' => $ad?->name,
            'destination' => $place, 'nights' => $nights, 'adults' => $adults, 'children' => $children,
            'travel_date' => $data->date($starts)->toDateString(), 'trip_type' => $children ? 'Family' : ($adults > 3 ? 'Group tour' : 'Honeymoon'), 'hotel_category' => '4 Star',
            'pickup' => 'Kolkata', 'drop_off' => 'Kolkata', 'assigned_to' => $agent->id,
        ], openConversation: false));
        $lead->update(['first_replied_at' => $lead->created_at->addMinutes(mt_rand(1, 25)), 'last_inbound_at' => $lead->created_at->addDays(2), 'quoted_amount' => $total]);

        $advance = round($total * 0.3, -2);
        $trip = $data->travel($data->at($asked + 3, '12:00'), fn () => $this->bookings->confirm($lead->refresh(), [
            'title' => "{$place} {$nights}N/".($nights + 1).'D', 'starts_on' => $data->date($starts)->toDateString(), 'nights' => $nights, 'adults' => $adults, 'children' => $children,
            'total' => $total, 'advance' => $advance, 'send_link' => false,
        ], $agent));

        foreach ($trip->invoices()->get() as $i => $invoice) {
            $paid = $i === 0 ? $asked + 4 : max($asked + 5, $starts - 16);
            $data->travel($data->at($paid, '16:30'), fn () => $this->cashier->record($invoice->refresh(), $this->invoices->remaining($invoice), $i === 0 ? 'upi' : 'bank_transfer', [], $agent));
        }

        $margin = mt_rand(12, 24) / 100;
        $trip->items()->update(['status' => 'confirmed', 'confirmed_at' => $data->at($starts - 12, '12:00')]);
        $trip->items()->whereNull('vendor')->update(['vendor' => explode(' ', $place)[0].' Travel Partners']);
        $this->papers($trip, $data->at($starts - 14, '12:00'));
        $trip->refresh()->update([
            'status' => 'completed', 'completed_at' => $data->at(-$endedAgo + 1, '09:00'), 'package_cost' => round($total * (1 - $margin), -2), 'package_sell' => $total,
            'pack_approved_at' => $data->at($starts - 6, '12:00'), 'pack_sent_at' => $data->at($starts - 6, '12:10'), 'itinerary_signed_at' => $data->at($starts - 20, '12:00'), 'itinerary_signed_name' => $name,
        ]);
        $this->review($data, $trip, $rating, $endedAgo);
    }

    /** Everything a past trip needed was collected and checked. */
    private function papers(Trip $trip, CarbonImmutable $at): void
    {
        $needs = collect(app(TripReadiness::class)->for($trip->load(TripReadiness::WITH))['needs'])->where('required', true);
        foreach ($trip->travellers as $traveller) {
            foreach ($needs as $need) {
                $traveller->documents()->create([
                    'trip_id' => $trip->id, 'type' => $need['type'], 'status' => 'verified', 'name_on_document' => $traveller->name,
                    'number' => 'Z0000'.mt_rand(1000, 9999), 'verified_by' => $trip->owner_id, 'verified_at' => $at,
                ]);
            }
        }
    }

    private function review(DemoData $data, Trip $trip, int $rating, int $endedAgo): void
    {
        if ($rating === 0) {
            return;
        }
        $words = [
            5 => ['Everything was ready before we asked. The driver and the hotels were lovely.', 'Best planned trip we have had. Already telling friends.', 'Small touches everywhere. Thank you for the anniversary cake.'],
            4 => ['Very good trip. One hotel was a little far from town.', 'Smooth from start to end. Would like more free time next time.'],
            2 => ['The second hotel was not what we were shown. The team fixed it, but it took a day.'],
        ][$rating];
        $at = $data->at(-max(1, $endedAgo - mt_rand(3, 8)), '20:15');
        $text = $words[mt_rand(0, count($words) - 1)];

        Review::query()->create([
            'trip_id' => $trip->id, 'customer_id' => $trip->customer_id, 'rating' => $rating, 'body' => $text, 'would_recommend' => $rating > 3, 'is_private' => $rating < 3,
            'requested_at' => $at->subDays(2), 'submitted_at' => $at, 'reply' => 'Thank you for travelling with us, '.$trip->customer->firstName().'.', 'reply_status' => 'approved',
            'replied_by' => $trip->owner_id, 'replied_at' => $at->addHours(14),
        ]);
    }

    private function oldEnquiry(DemoData $data, string $name, int $i): void
    {
        $places = [['Bhutan', 5, 52000], ['Bhutan', 4, 41000], ['Manali', 3, 13500], ['Bali', 6, 88000], ['Kerala', 4, 34000], ['Dubai', 4, 72000], ['Sikkim', 5, 24000], ['Thailand', 6, 78000], ['Kashmir', 5, 31000]];
        [$place, $nights, $each] = $places[mt_rand(0, count($places) - 1)];
        // More of them lately, so the weekly chart has a shape.
        $day = -(int) round(3 + ($i / count(self::PEOPLE)) ** 1.5 * 112);
        $adults = [2, 2, 2, 3, 4, 6][mt_rand(0, 5)];
        $channel = ['whatsapp', 'whatsapp', 'instagram', 'facebook', 'email', 'website', 'phone', 'walk_in'][mt_rand(0, 7)];
        $this->campaigns ??= Campaign::query()->whereIn('status', ['active', 'paused'])->orderBy('id')->get()->all();
        $campaign = mt_rand(0, 9) < 5 ? $this->campaigns[$i % count($this->campaigns)] : null;
        $isKnown = mt_rand(0, 9) > 1;

        $lead = $data->travel($data->at($day, sprintf('%02d:%02d', mt_rand(9, 21), mt_rand(0, 59))), fn () => $this->intake->capture($this->person($name, $data) + [
            'channel' => match ($campaign?->platform) {
                'facebook', 'instagram', 'whatsapp' => $campaign->platform,
                'google' => 'website',
                default => $channel,
            },
            'campaign_id' => $campaign?->id, 'source' => $campaign?->name, 'destination' => $place, 'nights' => $isKnown ? $nights : null, 'adults' => $adults,
            'travel_date' => $isKnown ? $data->date(mt_rand(35, 160))->toDateString() : null, 'trip_type' => $adults > 3 ? 'Group tour' : 'Family', 'hotel_category' => mt_rand(0, 2) ? '3 Star' : '4 Star',
            'assigned_to' => $data->team[['maya', 'arjun', 'sara'][mt_rand(0, 2)]]->id,
        ], openConversation: false));

        $status = $this->fate($day);
        $replied = $lead->created_at->addMinutes(mt_rand(1, 38));
        $wasQuoted = in_array($status, ['itinerary_sent', 'negotiating'], true) || ($status === 'lost' && mt_rand(0, 1)) || $status === 'dormant';
        $lead->fill([
            'first_replied_at' => $replied, 'last_outbound_at' => $replied->addDays($wasQuoted ? 2 : 0), 'last_inbound_at' => $lead->created_at->addDays(mt_rand(0, 3))->min(now()->subHours(5)),
            'quoted_amount' => $wasQuoted ? $each * $adults : null, 'quote_valid_until' => $wasQuoted ? $data->date($day + 9) : null, 'status' => LeadStatus::from($status),
        ]);
        if ($status === 'lost') {
            $lead->fill(['lost_reason' => ['Price too high', 'Booked elsewhere', 'Travel dates changed', 'No reply after many tries', 'Only asking', 'Price too high'][mt_rand(0, 5)], 'lost_at' => $lead->created_at->addDays(mt_rand(3, 14))->min(now())]);
        }
        $lead->save();
        FollowUp::query()->where('lead_id', $lead->id)->delete();
        if (in_array($status, ['info_pending', 'itinerary_sent', 'negotiating'], true)) {
            $this->nextFollowUp($lead, $day);
        }
    }

    private function fate(int $day): string
    {
        $n = mt_rand(0, 9);

        return match (true) {
            $day < -45 => $n < 7 ? 'lost' : 'dormant',
            $day < -14 => ['lost', 'lost', 'lost', 'negotiating', 'negotiating', 'itinerary_sent', 'itinerary_sent', 'dormant', 'info_pending', 'lost'][$n],
            default => ['info_pending', 'info_pending', 'itinerary_sent', 'itinerary_sent', 'negotiating', 'ready_for_itinerary', 'lost', 'info_pending', 'itinerary_sent', 'negotiating'][$n],
        };
    }

    private function nextFollowUp(Lead $lead, int $day): void
    {
        $isLate = $day < -12;
        $due = agency()->daytime($isLate ? now()->subHours(mt_rand(24, 80)) : now()->addHours(mt_rand(3, 90)));
        $followUp = FollowUp::query()->create(['lead_id' => $lead->id, 'rung' => $isLate ? 'call' : 'third', 'mode' => $isLate ? 'manual' : 'auto', 'due_at' => $due]);
        $lead->update(['next_follow_up_at' => $followUp->due_at, 'next_action' => $isLate ? 'Agent call' : 'Third nudge']);
    }

    /** The same contact for the same name, so a second trip belongs to one customer. */
    private function person(string $name, DemoData $data): array
    {
        $known = collect($data->rows['leads'])->firstWhere('name', $name);
        $email = $known['email'] ?? strtolower(str_replace(' ', '.', $name)).'@example.com';
        $phone = $known['phone'] ?? Customer::query()->where('email', $email)->value('phone') ?? '+91 55500 '.$this->phone++;

        return ['name' => $name, 'email' => $email, 'phone' => $phone, 'language' => 'English'];
    }
}
