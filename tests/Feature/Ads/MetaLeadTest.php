<?php

namespace Tests\Feature\Ads;

use App\Enums\Channel;
use App\Models\Automation;
use App\Models\Campaign;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\Message;
use App\Services\Connections\Connector;
use App\Services\Payments\Cashier;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeMeta;
use Tests\TestCase;

/** People who come from an ad on Facebook, Instagram or WhatsApp. */
class MetaLeadTest extends TestCase
{
    private const ANSWERS = ['full_name' => 'Ritu Agarwal', 'phone_number' => '+915550041001', 'email' => 'ritu@example.com', 'when_do_you_want_to_travel?' => '12 May 2027', 'how_many_people_are_going?' => '2', 'have_you_been_to_bhutan_before?' => 'no'];

    private FakeMeta $meta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->meta = FakeMeta::start();
        $this->meta->campaign('11', 'Sikkim in May');
        app(Connector::class)->connect(Integration::for('meta_ads'), ConnectMetaTest::KEYS + ['dataset_id' => '6600'], $this->owner());
        $this->meta->forget();
    }

    /** What Meta sends when something happens on the page. */
    private function deliver(array $entry, string $secret = 'ads-secret', ?Integration $to = null, string $object = 'page'): TestResponse
    {
        $body = json_encode(['object' => $object, 'entry' => [$entry]]);

        return $this->call('POST', '/webhooks/meta/'.($to ?? Integration::for('meta_ads'))->webhook_key, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret)], content: $body);
    }

    private function formNews(string $lead, string $page = '9900'): array
    {
        return ['id' => $page, 'time' => now()->timestamp, 'changes' => [['field' => 'leadgen', 'value' => ['leadgen_id' => $lead, 'page_id' => $page, 'form_id' => '777', 'ad_id' => 'ad-11', 'created_time' => now()->timestamp]]]];
    }

    private function look(): void
    {
        $this->actingAs($this->owner())->post(route('marketing.look'))->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_a_filled_in_form_is_a_lead_within_seconds(): void
    {
        $this->practise('whatsapp');
        $this->meta->lead('5001', '11', self::ANSWERS);
        $this->deliver($this->formNews('5001'), 'another-secret')->assertUnauthorized();
        $this->deliver($this->formNews('5001'))->assertOk();

        $lead = Lead::query()->sole();
        $campaign = Campaign::query()->sole();
        $this->assertSame(['Ritu Agarwal', 'ritu@example.com', '915550041001', 2, '2027-05-12', Channel::Facebook, 'Sikkim in May', $campaign->id], [$lead->name, $lead->email, $lead->phone_norm, $lead->adults, $lead->travel_date->toDateString(), $lead->channel, $lead->source, $lead->campaign_id]);
        $this->assertSame('Have you been to bhutan before: no', $lead->requests);
        $this->assertEquals(['platform' => 'meta_ads', 'campaign' => '11', 'ad' => 'ad-11', 'form' => '777', 'lead' => '5001'], $lead->ad_trace);
        $this->assertSame('page-token', collect($this->meta->calls)->firstWhere('path', '5001')['token']);
        // They get an answer at once.
        $this->assertSame(['whatsapp', 'out'], [Message::query()->sole()->conversation->channel->value, Message::query()->sole()->direction]);
        $this->assertNotNull(app(Connector::class)->card(Integration::for('meta_ads'))['webhook']['arrived_at']);

        // Meta tells twice, and we look ourselves: still one lead.
        $this->deliver($this->formNews('5001'))->assertOk();
        $this->look();
        $this->assertSame([1, 1], [Lead::query()->count(), Message::query()->count()]);
    }

    public function test_a_lead_whose_message_got_lost_is_found_later(): void
    {
        $this->travelTo('2027-02-10 07:00:00');
        $this->meta->lead('4999', '11', ['full_name' => 'Too old'] + self::ANSWERS, '2027-02-01T05:00:00+0000');
        $this->meta->lead('5001', '11', self::ANSWERS, '2027-02-10T06:30:00+0000', 'ig');
        $this->meta->lead('5002', '11', ['full_name' => '<test lead: dummy data for full_name>'], '2027-02-10T06:31:00+0000');
        $this->look();
        $this->assertSame(['Ritu Agarwal', Channel::Instagram], [Lead::query()->sole()->name, Lead::query()->sole()->channel]);
    }

    public function test_a_lead_of_a_campaign_we_do_not_know_yet_is_joined_later(): void
    {
        $this->meta->lead('5001', '22', self::ANSWERS);
        $this->deliver($this->formNews('5001'));
        $this->assertSame([null, 'Meta lead form'], [Lead::query()->sole()->campaign_id, Lead::query()->sole()->source]);
        $this->meta->campaign('22', 'Bhutan new');
        $this->look();
        $this->assertSame('Bhutan new', Lead::query()->sole()->campaign->name);
        $this->assertSame('Bhutan new', Lead::query()->sole()->source);
    }

    public function test_no_first_message_when_the_agency_switched_it_off(): void
    {
        $this->practise('whatsapp');
        Automation::query()->where('key', 'ad_lead_reply')->update(['enabled' => false]);
        $this->meta->lead('5001', '11', self::ANSWERS);
        $this->deliver($this->formNews('5001'));
        $this->assertSame([1, 0], [Lead::query()->count(), Message::query()->count()]);
    }

    public function test_news_about_forms_may_come_to_the_address_of_messenger(): void
    {
        $messenger = Integration::for('facebook');
        app(Connector::class)->connect($messenger, ['page_id' => '9900', 'access_token' => 'page-token', 'app_secret' => 'ads-secret'], $this->owner());
        $this->meta->lead('5001', '11', self::ANSWERS);
        $this->deliver($this->formNews('5001'), to: $messenger->fresh())->assertOk();
        $this->assertSame(1, Lead::query()->count());

        // And a chat may come to the address of the ads.
        $this->deliver(['id' => '9900', 'messaging' => [['sender' => ['id' => '88001'], 'recipient' => ['id' => '9900'], 'timestamp' => now()->getTimestampMs(), 'message' => ['mid' => 'm_1', 'text' => 'Hello']]]])->assertOk();
        $this->assertSame(2, Lead::query()->count());
    }

    public function test_a_page_of_someone_else_brings_nothing(): void
    {
        $first = agency();
        $this->agency();
        app(Connector::class)->connect(Integration::for('meta_ads'), ['ad_account_id' => '1', 'page_id' => '2'] + ConnectMetaTest::KEYS, $this->owner());
        $this->meta->lead('5001', '11', self::ANSWERS);
        // The same secret, but the address of another agency.
        $this->deliver($this->formNews('5001'))->assertOk();
        $this->assertSame([0, 0], [Lead::query()->count(), $this->inside($first, fn () => Lead::query()->count())]);
    }

    public function test_a_whatsapp_chat_from_an_ad_knows_its_campaign(): void
    {
        app(Connector::class)->connect(Integration::for('whatsapp'), ['phone_number_id' => '1001', 'business_account_id' => '2002', 'access_token' => 'token-1', 'app_secret' => 'wa-secret'], $this->owner());
        $campaign = Campaign::query()->sole();
        $campaign->update(['creative' => ['destination' => 'Sikkim']]);
        $this->deliver(['id' => '2002', 'changes' => [['field' => 'messages', 'value' => [
            'metadata' => ['phone_number_id' => '1001'], 'contacts' => [['wa_id' => '915550041001', 'profile' => ['name' => 'Ritu Agarwal']]],
            'messages' => [['from' => '915550041001', 'id' => 'wamid.1', 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => 'Hi, tell me more'],
                'referral' => ['source_url' => 'https://fb.me/x', 'source_id' => 'ad-11', 'source_type' => 'ad', 'headline' => 'Sikkim in May', 'ctwa_clid' => 'click-1']]],
        ]]]], 'wa-secret', Integration::for('whatsapp'), 'whatsapp_business_account')->assertOk();
        $lead = Lead::query()->sole();
        $this->assertSame([$campaign->id, 'Sikkim in May', 'Sikkim', Channel::WhatsApp], [$lead->campaign_id, $lead->source, $lead->destination, $lead->channel]);
        $this->assertSame('11', $lead->ad_trace['campaign']);
    }

    public function test_a_messenger_chat_from_an_ad_knows_its_campaign(): void
    {
        app(Connector::class)->connect(Integration::for('facebook'), ['page_id' => '9900', 'access_token' => 'page-token', 'app_secret' => 'ads-secret'], $this->owner());
        $this->deliver(['id' => '9900', 'messaging' => [['sender' => ['id' => '88001'], 'recipient' => ['id' => '9900'], 'timestamp' => now()->getTimestampMs(),
            'message' => ['mid' => 'm_1', 'text' => 'Price please', 'referral' => ['ref' => '', 'ad_id' => 'ad-11', 'source' => 'ADS', 'type' => 'OPEN_THREAD']]]]], to: Integration::for('facebook'))->assertOk();
        $this->assertSame(Campaign::query()->value('id'), Lead::query()->sole()->campaign_id);
    }

    public function test_meta_hears_which_leads_became_a_booking(): void
    {
        $this->meta->lead('5001', '11', self::ANSWERS);
        $this->deliver($this->formNews('5001'));
        $this->look();
        $events = fn () => array_map(fn (array $call) => $call['data'][0], $this->meta->sent('6600/events'));
        $this->assertSame([5001, 'system_generated', [hash('sha256', 'ritu@example.com')]], [$events()[0]['user_data']['lead_id'], $events()[0]['action_source'], $events()[0]['user_data']['em']]);

        $lead = Lead::query()->sole();
        $trip = $this->bookedTrip(lead: $lead);
        $this->look();
        $this->assertCount(2, $events(), 'It has a price now, but nobody has paid.');
        app(Cashier::class)->record($trip->invoices()->first(), 25200, 'upi');
        $this->look();
        $this->look();
        $this->assertCount(3, $events(), 'Each step is told once.');
        $this->assertSame([84000.0, 'INR'], [$events()[2]['custom_data']['value'], $events()[2]['custom_data']['currency']]);
        $this->assertSame(['new', 'quoted', 'booked'], $lead->fresh()->ad_trace['told']);
    }

    public function test_somebody_who_asks_again_stays_one_lead(): void
    {
        $lead = $this->lead(['name' => 'Ritu', 'phone' => '+91 55500 41001', 'destination' => null, 'travel_date' => null]);
        $this->meta->lead('5001', '11', self::ANSWERS);
        $this->deliver($this->formNews('5001'))->assertOk();
        $this->assertSame([1, 'Ritu', '2027-05-12', 'They wrote again through the form of your ad Sikkim in May.'], [Lead::query()->count(), $lead->refresh()->name, $lead->travel_date->toDateString(), $lead->needs_human_reason]);
    }
}
