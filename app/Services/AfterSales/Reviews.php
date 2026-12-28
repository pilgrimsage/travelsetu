<?php

namespace App\Services\AfterSales;

use App\Enums\Channel;
use App\Enums\TripStatus;
use App\Exceptions\UserFacing;
use App\Models\Customer;
use App\Models\Referral;
use App\Models\Review;
use App\Models\Trip;
use App\Models\User;
use App\Services\Ai\WritingDesk;
use App\Services\Automation\Automations;
use App\Services\Leads\LeadTimeline;
use App\Services\Messaging\Outbox;
use Illuminate\Support\Facades\DB;

/**
 * Asks travellers how the trip was. Unhappy answers go to the owner in
 * private. Replies are drafted by AI and sent only after a person approves.
 */
class Reviews
{
    public const PRIVATE_BELOW = 3;

    public function __construct(
        private readonly Outbox $outbox,
        private readonly WritingDesk $desk,
        private readonly Automations $automations,
        private readonly LeadTimeline $timeline,
    ) {}

    public function request(Trip $trip): Review
    {
        $trip->loadMissing(['review', 'customer', 'lead']);
        $review = $trip->review ?? $trip->review()->make()->fill(['customer_id' => $trip->customer_id]);
        if ($review->submitted_at !== null) {
            throw new UserFacing('This traveller has already left a review.');
        }

        // Nobody counts as asked when the message could not go out.
        return DB::transaction(function () use ($review, $trip) {
            $review->fill(['requested_at' => now()])->save();
            $this->tell($trip->customer, $trip, "Hi {$trip->customer->firstName()}, welcome back from {$trip->destination}! How was it? It takes one minute: ".route('public.review', $review->token), 'How was your trip?');

            return $review;
        });
    }

    public function submit(Review $review, int $rating, ?string $body, bool $wouldRecommend): void
    {
        if ($review->submitted_at !== null) {
            throw new UserFacing('You have already sent your review. Thank you.');
        }
        $isPrivate = $rating < self::PRIVATE_BELOW && $this->automations->isOn('low_rating_private');
        $review->update(['rating' => $rating, 'body' => $body, 'would_recommend' => $wouldRecommend, 'is_private' => $isPrivate, 'submitted_at' => now()]);
        $isPrivate && $this->automations->count('low_rating_private');

        $review->loadMissing(['customer', 'trip.lead']);
        $review->update(['reply' => $this->desk->reviewReply($review), 'reply_status' => 'draft']);
        if ($lead = $review->trip?->lead) {
            $this->timeline->add($lead, 'review', "{$rating} star review", $body, $review);
        }
    }

    public function approveReply(Review $review, string $text, User $by): void
    {
        if ($review->submitted_at === null || $review->reply_status === 'approved') {
            throw new UserFacing($review->submitted_at ? 'This review already has your reply.' : 'There is no review yet.');
        }
        $review->loadMissing(['customer', 'trip.lead']);
        $this->tell($review->customer, $review->trip, $text, 'Thank you for your review');
        $review->update(['reply' => $text, 'reply_status' => 'approved', 'replied_by' => $by->id, 'replied_at' => now()]);
    }

    /** Ask a happy traveller to bring a friend. The friend's enquiry is linked back to them. */
    public function askReferral(Customer $customer): Referral
    {
        if ($customer->marketing_paused_at !== null) {
            throw new UserFacing("{$customer->firstName()} does not want offers from us.");
        }
        if (Referral::query()->where('customer_id', $customer->id)->where('status', 'asked')->where('created_at', '>', now()->subDays(90))->exists()) {
            throw new UserFacing("{$customer->firstName()} was asked already. Nobody is asked twice in three months.");
        }
        $gift = agency()->setting('aftersales.friend_gift');
        $promise = $gift ? " When they book, you both get {$gift}." : '';
        $text = "{$customer->firstName()}, thank you for travelling with us. If a friend is planning a trip, share this link with them.{$promise} {$this->referralLink($customer)}";

        return DB::transaction(function () use ($customer, $text) {
            $referral = Referral::query()->create(['customer_id' => $customer->id, 'name' => 'Waiting for a friend', 'status' => 'asked']);
            $this->tell($customer, null, $text, 'Bring a friend');

            return $referral;
        });
    }

    /** The enquiry form, with a mark that says who sent the friend. */
    public function referralLink(Customer $customer): string
    {
        return route('public.enquiry', ['key' => agency()->form_key, 'ref' => $customer->id.'-'.self::signature($customer)]);
    }

    /** Short proof that a referral link was made by us and not typed by someone. */
    public static function signature(Customer $customer): string
    {
        return substr(hash_hmac('sha256', "referral:{$customer->agency_id}:{$customer->id}", (string) config('app.key')), 0, 12);
    }

    /** Trips that came home lately and have not been asked. */
    public function waiting(int $days = 30)
    {
        return Trip::query()->with('customer')->booked()->where('status', '<>', TripStatus::Travelling)
            ->whereBetween('ends_on', [agency()->today()->subDays($days), agency()->today()->subDay()])
            ->whereDoesntHave('review', fn ($q) => $q->whereNotNull('requested_at'))->orderByDesc('ends_on');
    }

    public function numbers(): array
    {
        $row = Review::query()->submitted()->selectRaw('count(*) as total, avg(rating) as average, count(case when would_recommend then 1 end) as recommend, count(would_recommend) as answered, count(case when rating = 5 then 1 end) as five, count(case when is_private then 1 end) as private')->first();
        $customers = Customer::query()->whereHas('trips', fn ($q) => $q->booked())->count();
        $repeat = Customer::query()->whereHas('trips', fn ($q) => $q->booked(), '>=', 2)->count();

        return [
            'total' => (int) $row->total, 'average' => $row->average === null ? null : round((float) $row->average, 1),
            'recommend' => $row->answered ? (int) round($row->recommend / $row->answered * 100) : null,
            'referrals' => Referral::query()->where('status', '<>', 'asked')->count(), 'referral_bookings' => Referral::query()->where('status', 'booked')->count(),
            'repeat' => $customers ? (int) round($repeat / $customers * 100) : null, 'customers' => $customers, 'private' => (int) $row->private,
        ];
    }

    private function tell(Customer $customer, ?Trip $trip, string $text, string $subject): void
    {
        $lead = $trip?->lead ?? $customer->leads()->latest('id')->first();
        $options = ['subject' => $subject, 'starts_ladder' => false];
        if ($lead) {
            [$message, $reason] = $this->outbox->reach($lead, $text, $options);
            if ($message === null) {
                throw new UserFacing($reason ?? 'The message could not be sent.');
            }

            return;
        }
        $conversation = $this->outbox->openForCustomer($customer, $customer->phone ? Channel::WhatsApp : Channel::Email) ?? throw new UserFacing("{$customer->name} has no phone number or email.");
        $this->outbox->send($conversation, $text, 'system', null, $options);
    }
}
