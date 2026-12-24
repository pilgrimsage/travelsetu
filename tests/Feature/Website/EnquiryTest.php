<?php

namespace Tests\Feature\Website;

use App\Models\Campaign;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\ShareEvent;
use Tests\TestCase;

/** The enquiry form and the digital card, open to everyone. */
class EnquiryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->practise('whatsapp');
    }

    private function send(array $data = [])
    {
        return $this->postJson(route('public.enquiry.store', agency()->form_key), $data + ['name' => 'Neha Kulkarni', 'phone' => '+91 55500 81818', 'destination' => 'Bali', 'travel_date' => '2027-05-10', 'nights' => 6, 'adults' => 2, 'consent' => true]);
    }

    public function test_the_form_is_open_for_a_new_agency_and_makes_a_lead(): void
    {
        $this->get(route('public.enquiry', agency()->form_key))->assertOk()->assertInertia(fn ($page) => $page->where('open', true));
        $this->send()->assertOk()->assertJson(['name' => 'Neha Kulkarni']);

        $lead = Lead::query()->sole();
        $this->assertSame(['website', 'Website', 'Bali', 6], [$lead->channel->value, $lead->source, $lead->destination, $lead->nights]);
    }

    public function test_the_same_person_and_place_stay_one_lead(): void
    {
        $this->send(['nights' => null]);
        $this->send(['email' => 'neha@example.com']);
        $lead = Lead::query()->sole();
        $this->assertSame([6, 'neha@example.com'], [$lead->nights, $lead->email]);

        $this->send(['destination' => 'Kerala']);
        $this->assertSame(2, Lead::query()->count());
    }

    public function test_what_is_missing_is_asked_for(): void
    {
        $this->send(['name' => ''])->assertJsonValidationErrors('name');
        $this->send(['phone' => null])->assertJsonValidationErrors('phone');
        $this->send(['phone' => null, 'email' => 'neha@example.com'])->assertOk();
        $this->send(['consent' => false])->assertJsonValidationErrors('consent');
        $this->send(['travel_date' => '2027-02-10'])->assertJsonValidationErrors('travel_date');
        $this->send(['phone' => ['a' => 1], 'name' => ['x']])->assertUnprocessable();
    }

    public function test_robots_think_it_worked(): void
    {
        $this->send(['company_website' => 'https://spam.example'])->assertOk();
        $this->assertSame(0, Lead::query()->count());
    }

    public function test_the_ad_that_brought_them_is_remembered(): void
    {
        $campaign = Campaign::query()->create(['name' => 'Bali in May', 'platform' => 'meta', 'type' => 'leads', 'status' => 'active']);
        $this->send(['c' => $campaign->id]);
        $this->assertSame([$campaign->id, 'Bali in May'], [Lead::query()->sole()->campaign_id, Lead::query()->sole()->source]);

        $mine = agency();
        $this->agency();
        $this->send(['c' => $campaign->id, 'ref' => ['x' => 'y']])->assertOk();
        $this->assertNull(Lead::query()->sole()->campaign_id, 'A campaign of another agency means nothing here.');
        $this->assertNotSame($mine->id, agency()->id);
    }

    public function test_a_closed_form_takes_nothing(): void
    {
        Integration::for('website_form')->update(['status' => 'disconnected']);
        $this->send()->assertForbidden();
        Integration::for('website_form')->update(['status' => 'connected']);
        agency()->forceFill(['status' => 'suspended'])->save();
        $this->send()->assertForbidden();
        $this->assertSame(0, Lead::query()->count());
    }

    public function test_the_form_may_sit_in_another_website_but_private_pages_may_not(): void
    {
        $this->assertNull($this->get(route('public.enquiry', agency()->form_key))->headers->get('X-Frame-Options'));
        $trip = $this->bookedTrip();
        $this->get(route('public.trip', $trip->portal_token))->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Robots-Tag', 'noindex');
    }

    public function test_the_form_slows_down_a_flood(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->send(['phone' => "+91 55500 8{$i}818"])->assertOk();
        }
        $this->send()->assertTooManyRequests();
    }

    public function test_the_card_counts_people_and_not_previews(): void
    {
        $url = route('public.card', agency()->slug);
        $this->get($url, ['User-Agent' => 'WhatsApp/2.23'])->assertOk();
        $this->actingAs($this->owner())->get($url)->assertOk();
        auth()->logout();
        $this->get($url, ['User-Agent' => 'Mozilla/5.0 (iPhone) Safari/605'])->assertOk()->assertInertia(fn ($page) => $page->where('meta.title', agency()->name));
        $this->assertSame(1, ShareEvent::query()->where('kind', 'view')->count());

        $this->get(route('public.card.contact', agency()->slug))->assertOk()->assertHeader('content-type', 'text/vcard; charset=utf-8')->assertSee('BEGIN:VCARD', false);
        $this->get(route('public.card', 'nobody'))->assertNotFound();
    }

    public function test_the_front_page_shows_the_plans(): void
    {
        $this->tenancy()->forget();
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->component('public/Landing')->has('plans', 3));
    }

    public function test_a_visitor_from_a_search_ad_keeps_the_click(): void
    {
        $this->get(route('public.enquiry', ['key' => agency()->form_key, 'gclid' => 'Cj0KCQiA-click_1']))->assertInertia(fn ($page) => $page->where('click', 'Cj0KCQiA-click_1'));
        $this->get(route('public.enquiry', ['key' => agency()->form_key, 'gclid' => '<script>']))->assertInertia(fn ($page) => $page->where('click', null));
        $this->send(['gclid' => 'Cj0KCQiA-click_1'])->assertOk();
        $this->assertEquals(['platform' => 'google_ads', 'click' => 'Cj0KCQiA-click_1'], Lead::query()->sole()->ad_trace);
    }
}
