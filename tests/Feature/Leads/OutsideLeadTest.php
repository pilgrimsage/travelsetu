<?php

namespace Tests\Feature\Leads;

use App\Enums\Channel;
use App\Models\Campaign;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\Message;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Listing sites and an agency's own website can send leads to one address. */
class OutsideLeadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->practise('whatsapp');
    }

    private function send(array $data, ?string $key = null): TestResponse
    {
        return $this->postJson(route('webhooks.leads', $key ?? Integration::for('website_form')->webhook_key), $data);
    }

    public function test_other_names_for_the_same_things_are_understood(): void
    {
        $campaign = Campaign::query()->create(['name' => 'TravelTriangle', 'platform' => 'google', 'channels' => ['google'], 'status' => 'active']);
        $this->send([
            'lead_id' => 'TT-889', 'source' => 'traveltriangle', 'customer' => ['full_name' => 'Ritu Agarwal', 'phone_number' => '+91 55500 41001', 'email_id' => 'ritu@example.com'],
            'destination' => 'Bhutan', 'travel_date' => '12/05/2027', 'no_of_adults' => '2', 'comments' => 'Vegetarian food please', 'pets' => 'one dog', 'utm_source' => 'x',
        ])->assertOk()->assertJson(['ok' => true]);
        $lead = Lead::query()->sole();
        $this->assertSame(['Ritu Agarwal', '915550041001', 'ritu@example.com', 'Bhutan', '2027-05-12', 2, Channel::Website, $campaign->id], [$lead->name, $lead->phone_norm, $lead->email, $lead->destination, $lead->travel_date->toDateString(), $lead->adults, $lead->channel, $lead->campaign_id]);
        $this->assertSame("Vegetarian food please\nPets: one dog", $lead->requests);
        $this->assertSame(1, Message::query()->where('direction', 'out')->count());
    }

    public function test_a_lead_nobody_can_answer_is_sent_back(): void
    {
        $this->send(['name' => 'Ritu'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->send(['name' => 'Ritu', 'phone' => '+91 55500 41001'], 'no-such-key')->assertNotFound();
        $this->assertSame(0, Lead::query()->count());
    }

    public function test_the_address_closes_with_the_form_and_with_the_account(): void
    {
        $key = Integration::for('website_form')->webhook_key;
        agency()->update(['status' => 'suspended']);
        $this->send(['name' => 'Ritu', 'phone' => '+91 55500 41001'], $key)->assertForbidden();
        agency()->update(['status' => 'active']);
        Integration::for('website_form')->update(['status' => 'disconnected']);
        $this->send(['name' => 'Ritu', 'phone' => '+91 55500 41001'], $key)->assertNotFound();
    }
}
