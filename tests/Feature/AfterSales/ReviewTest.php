<?php

namespace Tests\Feature\AfterSales;

use App\Exceptions\UserFacing;
use App\Models\Automation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Referral;
use App\Models\Review;
use App\Models\Trip;
use App\Services\AfterSales\Reviews;
use App\Services\Payments\Cashier;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** One minute of feedback, a reply that a person approves, and a friend. */
class ReviewTest extends TestCase
{
    private Reviews $reviews;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->practise('whatsapp');
        $this->reviews = app(Reviews::class);
    }

    private function homeAgain(): Trip
    {
        $trip = $this->bookedTrip(['advance' => 84000]);
        app(Cashier::class)->record($trip->invoices()->sole(), 84000, 'upi');
        $trip->update(['starts_on' => '2027-02-01', 'ends_on' => '2027-02-06', 'status' => 'completed']);

        return $trip->fresh();
    }

    private function answer(Review $review, int $stars, string $body = ''): TestResponse
    {
        return $this->post(route('public.review.store', $review->token), ['rating' => $stars, 'body' => $body, 'would_recommend' => $stars > 3]);
    }

    public function test_a_low_rating_stays_private_and_a_reply_waits_for_approval(): void
    {
        $review = $this->reviews->request($this->homeAgain());
        $before = Message::query()->count();
        $this->answer($review, 2, 'The hotel was cold.')->assertSessionHasNoErrors();

        $review->refresh();
        $this->assertTrue($review->is_private);
        $this->assertSame('draft', $review->reply_status);
        $this->assertNotEmpty($review->reply);
        $this->assertSame($before, Message::query()->count(), 'Nothing goes out before a person has read it.');

        $reply = ['text' => 'We are sorry. Your next stay is on us.'];
        $this->actingAs($this->personWith('feedback', 2))->post(route('feedback.reply', $review), $reply)->assertForbidden();
        $this->actingAs($this->personWith('feedback', 3))->post(route('feedback.reply', $review), $reply)->assertSessionHasNoErrors();
        $this->assertSame('approved', $review->fresh()->reply_status);
        $this->assertSame('We are sorry. Your next stay is on us.', Message::query()->latest('id')->value('body'));
        $this->post(route('feedback.reply', $review), ['text' => 'Again'])->assertSessionHasErrors('form');
    }

    public function test_a_review_can_be_given_once(): void
    {
        $review = $this->reviews->request($this->homeAgain());
        $this->answer($review, 5);
        $this->answer($review, 1)->assertSessionHasErrors('form');
        $this->answer($review, 9)->assertSessionHasErrors('rating');
        $this->assertSame(5, $review->fresh()->rating);
    }

    public function test_everyone_sees_the_public_review_link_whatever_they_rated(): void
    {
        agency()->putSettings(['review_link' => 'https://reviews.example/us']);
        foreach ([1, 5] as $stars) {
            $review = $this->reviews->request($this->homeAgain());
            $this->answer($review, $stars);
            $this->get(route('public.review', $review->token))->assertInertia(fn ($page) => $page->where('share.public', 'https://reviews.example/us')->where('share.friend', $stars === 5 ? fn ($link) => str_contains($link, '/f/') : null));
        }
    }

    public function test_someone_who_could_not_be_reached_was_not_asked(): void
    {
        $trip = $this->homeAgain();
        $trip->lead->update(['phone' => null, 'email' => null]);
        $trip->customer->update(['phone' => null, 'email' => null]);
        $trip->lead->conversations()->get()->each->delete();
        try {
            $this->reviews->request($trip->fresh());
            $this->fail('There is nobody to write to.');
        } catch (UserFacing) {
            $this->assertSame(0, Review::query()->count());
        }
    }

    public function test_the_low_rating_rule_can_be_switched_off(): void
    {
        Automation::query()->where('key', 'low_rating_private')->update(['enabled' => false]);
        $review = $this->reviews->request($this->homeAgain());
        $this->answer($review, 1);
        $this->assertFalse($review->fresh()->is_private);
    }

    public function test_a_friend_who_writes_is_counted_for_the_customer_who_sent_them(): void
    {
        $customer = $this->homeAgain()->customer;
        $this->reviews->askReferral($customer);
        parse_str(parse_url($this->reviews->referralLink($customer), PHP_URL_QUERY), $query);
        $form = ['name' => 'Friend Kapoor', 'phone' => '+91 55500 71717', 'destination' => 'Bali', 'adults' => 2, 'consent' => true];

        $this->postJson(route('public.enquiry.store', agency()->form_key), $form + ['ref' => $customer->id.'-forged000000'])->assertOk();
        $this->assertSame(0, Referral::query()->where('status', 'received')->count());

        $this->postJson(route('public.enquiry.store', agency()->form_key), ['phone' => '+91 55500 72727'] + $form + $query)->assertOk();
        $referral = Referral::query()->sole();
        $this->assertSame(['received', $customer->id], [$referral->status, $referral->customer_id]);
        $this->assertContains('referral', Lead::query()->findOrFail($referral->lead_id)->labels);
    }

    public function test_nobody_is_asked_for_a_friend_twice(): void
    {
        $customer = $this->homeAgain()->customer;
        $this->reviews->askReferral($customer);
        $this->expectException(UserFacing::class);
        $this->reviews->askReferral($customer);
    }

    public function test_a_gift_is_promised_only_when_the_agency_set_one(): void
    {
        $this->reviews->askReferral($this->homeAgain()->customer);
        $this->assertStringNotContainsString('both get', Message::query()->latest('id')->value('body'));

        agency()->putSettings(['aftersales' => ['friend_gift' => 'an added night']]);
        $this->reviews->askReferral($this->homeAgain()->customer);
        $this->assertStringContainsString('you both get an added night', Message::query()->latest('id')->value('body'));
    }
}
