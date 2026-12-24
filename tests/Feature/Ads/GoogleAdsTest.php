<?php

namespace Tests\Feature\Ads;

use App\Enums\Channel;
use App\Jobs\PublishCampaign;
use App\Models\AdAudience;
use App\Models\Campaign;
use App\Models\CampaignStat;
use App\Models\Integration;
use App\Models\Lead;
use App\Services\Connections\Connector;
use App\Services\Payments\Cashier;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeGoogle;
use Tests\TestCase;

/** An agency's own Google Ads account: search ads, their numbers, leads, groups and bookings. */
class GoogleAdsTest extends TestCase
{
    private FakeGoogle $google;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        agency()->putSettings(['leads' => ['privacy_url' => 'https://bhutan-desk.example/privacy']]);
        $this->actingAs($this->owner());
        $this->google = FakeGoogle::start();
    }

    private function connect(array $data = []): TestResponse
    {
        return $this->post(route('settings.integrations.connect', Integration::for('google_ads')), $data + ['customer_id' => '123-456-7890', 'service_account' => FakeGoogle::keyFile()]);
    }

    private function connected(array $more = []): void
    {
        $this->connect($more)->assertRedirect()->assertSessionHasNoErrors();
        app(Connector::class)->practise(Integration::for('website_form'), $this->owner());
        $this->google->forget();
    }

    private function form(array $data = []): array
    {
        return array_replace_recursive(['name' => 'Bhutan in spring', 'status' => 'active', 'goal' => 'Leads', 'channels' => ['google'], 'budget_kind' => 'daily', 'budget' => 1000, 'starts_on' => '2027-02-10', 'ends_on' => '2027-02-28',
            'audience' => ['locations' => ['Kolkata', 'Thimphu'], 'age' => '25-54', 'gender' => 'women', 'languages' => ['English', 'Klingon']],
            'creative' => ['cta' => 'Get a quote', 'tap' => 'form', 'ask' => ['travel_date', 'people'], 'destination' => 'Bhutan', 'keywords' => ['bhutan tour package', 'bhutan trip'],
                'headlines' => ['Bhutan tour packages', 'Five nights in Bhutan', 'Small groups, good hotels'], 'texts' => ['See the Tiger\'s Nest with a guide who grew up there.', 'Tell us your dates and get a price today.']]], $data);
    }

    private function make(array $data = []): TestResponse
    {
        return $this->post(route('marketing.store'), $this->form($data));
    }

    private function look(string $at = '2027-02-10 06:30:00'): void
    {
        $this->travelTo($at);
        $this->post(route('marketing.look'))->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_the_key_file_opens_the_account_without_a_developer_token(): void
    {
        $this->connect(['manager_id' => '999-888-7777'])->assertRedirect()->assertSessionHasNoErrors();
        $account = Integration::for('google_ads');
        $this->assertSame(['connected', 'Bhutan Desk', '1234567890'], [$account->status, $account->config['account_name'], $account->config['customer_id']]);

        $claims = json_decode(base64_decode(strtr(explode('.', $this->google->sent('token')[0]['assertion'])[1], '-_', '+/')), true);
        $this->assertSame(['travelsetu@bhutan-desk.iam.gserviceaccount.com', 'https://oauth2.googleapis.com/token', 3600], [$claims['iss'], $claims['aud'], $claims['exp'] - $claims['iat']]);
        $this->assertCount(1, $this->google->sent('token'), 'One token lasts for all calls of an hour.');
        $headers = $this->google->calls[1]['headers'];
        $this->assertSame('9998887777', $headers['login-customer-id']);
        $this->assertArrayNotHasKey('developer-token', $headers);
        $this->get(route('settings.show', 'marketing'))->assertOk()->assertSee('Bhutan Desk')->assertDontSee('PRIVATE KEY');
    }

    public function test_wrong_keys_and_wrong_accounts_are_explained(): void
    {
        $this->connect(['service_account' => '{"type":"authorized_user"}'])->assertSessionHasErrors('service_account');
        $this->connect(['customer_id' => '12345'])->assertSessionHasErrors('customer_id');
        $this->connect(['service_account' => str_replace('MII', 'MIX', FakeGoogle::keyFile())])->assertSessionHasErrors('form');
        $this->google->account['manager'] = true;
        $this->connect()->assertSessionHasErrors('form');
        $this->assertStringContainsString('This is a manager account', session('errors')->first('form'));
        $this->google->account = ['currencyCode' => 'USD'] + $this->google->account;
        unset($this->google->account['manager']);
        $this->connect()->assertSessionHasErrors('form');
        $this->assertStringContainsString('counts in USD', session('errors')->first('form'));
        $this->google->refuses['FROM customer'] = [403, 'The caller does not have permission. Add the service account as a user.'];
        $this->connect()->assertSessionHasErrors(['form' => 'Google said: The caller does not have permission. Add the service account as a user.']);
        $this->assertSame('disconnected', Integration::for('google_ads')->status);
    }

    public function test_a_search_campaign_is_made_in_one_go_and_then_switched_on(): void
    {
        $this->connected();
        $this->make()->assertSessionHasNoErrors()->assertSessionHas('success', 'The ad is on its way to Google. They look at it before it shows, which mostly takes less than a day.');
        $campaign = Campaign::query()->sole();
        $copy = $campaign->platforms()->sole();

        $budget = $this->google->made('campaignBudget')[0];
        $this->assertSame(['1000000000', 'DAILY', false], [$budget['amountMicros'], $budget['period'], $budget['explicitlyShared']]);
        $made = $this->google->made('campaign')[0];
        $this->assertSame(["Bhutan in spring ({$copy->id})", 'PAUSED', 'SEARCH', '2027-02-28 23:59:59', false], [$made['name'], $made['status'], $made['advertisingChannelType'], $made['endDateTime'], $made['networkSettings']['targetContentNetwork']]);
        $this->assertArrayHasKey('targetSpend', $made);
        $who = $this->google->made('campaignCriterion');
        $this->assertSame(['geoTargetConstants/1007828', 'geoTargetConstants/1001234'], array_column(array_column($who, 'location'), 'geoTargetConstant'), 'The big Kolkata at home, and Thimphu abroad.');
        $this->assertSame(['languageConstants/1000'], array_column(array_column($who, 'language'), 'languageConstant'));
        $what = $this->google->made('adGroupCriterion');
        $this->assertSame([['text' => 'bhutan tour package', 'matchType' => 'PHRASE'], ['text' => 'bhutan trip', 'matchType' => 'PHRASE']], array_column($what, 'keyword'));
        $this->assertSame(['AGE_RANGE_18_24', 'AGE_RANGE_55_64', 'AGE_RANGE_65_UP'], array_column(array_column($what, 'ageRange'), 'type'));
        $this->assertSame([['type' => 'MALE']], array_column($what, 'gender'));
        $ad = $this->google->made('adGroupAd')[0]['ad'];
        $this->assertCount(3, $ad['responsiveSearchAd']['headlines']);
        $this->assertStringContainsString("c={$campaign->id}", $ad['finalUrls'][0]);

        $form = $this->google->made('asset', 1)[0]['leadFormAsset'];
        $account = Integration::for('google_ads');
        $this->assertSame([['inputType' => 'FULL_NAME'], ['inputType' => 'PHONE_NUMBER']], array_slice($form['fields'], 0, 2));
        $this->assertSame([route('webhooks.google-leads', $account->webhook_key), $account->webhookToken()], [$form['deliveryMethods'][0]['webhook']['advertiserWebhookUrl'], $form['deliveryMethods'][0]['webhook']['googleSecret']]);
        $this->assertSame('ENABLED', $this->google->sent('campaigns:mutate')[0]['operations'][0]['update']['status']);
        $this->assertSame(['review', ['Google does not know the language Klingon, so the ad runs without it.']], [$copy->status, $copy->parts['remarks']]);
        $this->assertSame('customers/1234567890/campaignBudgets/101', $copy->parts['budget']);
    }

    public function test_the_ad_runs_without_a_form_when_google_keeps_that_back(): void
    {
        $this->connected();
        $this->google->refuses['leadFormAsset'] = [400, 'This account can\'t use lead forms yet.'];
        $this->make()->assertSessionHasNoErrors();
        $copy = Campaign::query()->sole()->platforms()->sole();
        $this->assertSame(['review', 'ENABLED'], [$copy->status, $this->google->sent('campaigns:mutate')[0]['operations'][0]['update']['status']]);
        $this->assertContains("The form inside the ad could not be added, so the ad opens your enquiry page. Google said: This account can't use lead forms yet.", $copy->parts['remarks']);

        // An ad that opens the page asks for no form at all.
        $this->google->forget();
        $this->make(['name' => 'Second', 'creative' => ['tap' => 'page']])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->google->sent('googleAds:mutate'));
    }

    public function test_a_refused_campaign_says_why_and_nothing_is_left_behind(): void
    {
        $this->connected();
        $this->google->refuses['googleAds:mutate'] = [400, 'The keyword text has too many words.'];
        $this->make();
        $campaign = Campaign::query()->sole();
        $this->assertSame(['paused', 'Google said: The keyword text has too many words.'], [$campaign->status, $campaign->paused_reason]);
        $this->assertNull($campaign->platforms()->sole()->external_id);
        $this->make(['name' => 'X', 'audience' => ['locations' => ['Atlantis']]]);
        $this->assertStringContainsString('Google does not know the place "Atlantis"', Campaign::query()->latest('id')->first()->paused_reason);
        $this->make(['creative' => ['headlines' => ['One'], 'keywords' => null]])->assertSessionHasErrors(['creative.keywords']);
    }

    public function test_a_lost_answer_does_not_make_the_campaign_twice(): void
    {
        $this->connected();
        $this->google->loses = 'googleAds:mutate';
        $this->make()->assertSessionHasNoErrors();
        $copy = Campaign::query()->sole()->platforms()->sole();
        $this->assertSame(['waiting', null], [$copy->status, $copy->external_id], 'Google could not be reached, so it is tried again.');

        // This time the answer about the form gets lost. The ad waits for its form.
        $this->google->forget();
        $this->google->loses = 'googleAds:mutate';
        PublishCampaign::dispatchSync($copy->id);
        $this->assertSame(['waiting', []], [$copy->fresh()->status, $this->google->made('campaign')]);
        PublishCampaign::dispatchSync($copy->id);
        $copy->refresh();
        $this->assertCount(1, $this->google->campaigns);
        $this->assertSame(['review', (string) array_key_first($this->google->campaigns), 'customers/1234567890/campaignBudgets/101'], [$copy->status, $copy->external_id, $copy->parts['budget']]);
        $this->assertCount(1, $copy->parts['remarks'], 'What the person should know is said once.');
    }

    public function test_pausing_and_money(): void
    {
        $this->connected();
        $this->make();
        $campaign = Campaign::query()->sole();
        $this->google->forget();
        $this->post(route('marketing.status', $campaign), ['status' => 'paused'])->assertSessionHasNoErrors();
        $this->assertSame(['update' => ['resourceName' => 'customers/1234567890/campaigns/102', 'status' => 'PAUSED'], 'updateMask' => 'status'], $this->google->sent('campaigns:mutate')[0]['operations'][0]);
        $this->post(route('marketing.status', $campaign), ['status' => 'active']);
        $this->patch(route('marketing.update', $campaign), $this->form(['budget' => 1500, 'ends_on' => '2027-03-10']))->assertSessionHasNoErrors();
        $this->assertSame([['update' => ['resourceName' => 'customers/1234567890/campaignBudgets/101', 'amountMicros' => '1500000000'], 'updateMask' => 'amount_micros']], $this->google->sent('campaignBudgets:mutate')[0]['operations']);
        $this->assertSame(['endDateTime' => '2027-03-10 23:59:59'], array_intersect_key($this->google->sent('campaigns:mutate')[2]['operations'][0]['update'], ['endDateTime' => 1]));
        $this->assertSame([1500.0, '2027-03-10'], [$campaign->refresh()->budget_daily, $campaign->ends_on->toDateString()]);
        // Nothing changed by the next look.
        $this->look();
        $this->assertSame([1500.0, '2027-03-10', 'active'], [$campaign->refresh()->budget_daily, $campaign->ends_on->toDateString(), $campaign->status]);
    }

    public function test_campaigns_that_were_made_at_google_come_in(): void
    {
        $this->google->campaign('55', 'Search, Bhutan');
        $this->google->campaign('56', 'Shared budget', budget: ['explicitlyShared' => true]);
        $this->google->campaign('57', 'Broken rules', 'NOT_ELIGIBLE', ['HAS_ADS_DISAPPROVED']);
        $this->google->campaign('58', 'Off and free', 'PAUSED');
        $this->google->refusals = [['57', 'DESTINATION_NOT_WORKING']];
        $this->google->day('55', '2027-02-09', 640.5, 2);
        $this->google->day('55', '2027-02-10', 120, 0.6);
        $this->connect()->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(['Search, Bhutan', 'Shared budget', 'Broken rules'], Campaign::query()->pluck('name')->all());
        $campaign = Campaign::query()->where('name', 'Search, Bhutan')->sole();
        $this->assertSame([['google'], 1000.0, null, 'active'], [$campaign->channels, $campaign->budget_daily, $campaign->ends_on, $campaign->status]);
        $this->assertSame([[640.5, 2], [120.0, 1]], $campaign->stats()->orderBy('date')->get()->map(fn (CampaignStat $day) => [$day->spend, $day->leads])->all());
        $broken = Campaign::query()->where('name', 'Broken rules')->sole()->platforms()->sole();
        $this->assertSame(['refused', 'Google did not approve the ad. Its reason: Destination not working.'], [$broken->status, $broken->note]);

        $shared = Campaign::query()->where('name', 'Shared budget')->sole();
        $this->patch(route('marketing.update', $shared), $this->form(['name' => 'Shared budget', 'budget' => 2000, 'ends_on' => null]))->assertSessionHasErrors('form');
        $this->assertStringContainsString('shares its budget', session('errors')->first('form'));
    }

    /** What Google posts the moment somebody sends the form of an ad. */
    private function news(array $data = []): array
    {
        return $data + ['lead_id' => 'TeSter-1', 'api_version' => '1.0', 'form_id' => 104, 'campaign_id' => 55, 'google_key' => Integration::for('google_ads')->webhookToken(), 'is_test' => false, 'gcl_id' => 'click-1', 'creative_id' => 7, 'user_column_data' => [
            ['column_name' => 'Full Name', 'string_value' => 'Ritu Agarwal', 'column_id' => 'FULL_NAME'], ['column_name' => 'User Phone', 'string_value' => '+915550041001', 'column_id' => 'PHONE_NUMBER'], ['column_name' => 'When do you want to travel?', 'string_value' => '12 May 2027', 'column_id' => 'TRAVEL_DATE'],
        ]];
    }

    private function deliver(array $data = []): TestResponse
    {
        return $this->postJson(route('webhooks.google-leads', Integration::for('google_ads')->webhook_key), $this->news($data));
    }

    public function test_a_lead_from_a_search_ad_arrives_at_once(): void
    {
        $this->google->campaign('55', 'Search, Bhutan');
        $this->connected();
        $this->practise('whatsapp');
        $this->deliver(['google_key' => 'wrong'])->assertUnauthorized();
        $this->deliver(['is_test' => true])->assertOk();
        $this->assertSame(0, Lead::query()->count());
        $this->assertNotNull(app(Connector::class)->card(Integration::for('google_ads'))['webhook']['arrived_at']);

        $this->deliver()->assertOk()->assertExactJson([]);
        $lead = Lead::query()->sole();
        $this->assertSame(['Ritu Agarwal', '915550041001', '2027-05-12', Channel::Website, 'Search, Bhutan', 'click-1'], [$lead->name, $lead->phone_norm, $lead->travel_date->toDateString(), $lead->channel, $lead->source, $lead->ad_trace['click']]);

        // Google sends it again, and its own list knows it by another number.
        $this->deliver();
        $this->google->leads[] = ['id' => '999', 'campaign' => 'customers/1234567890/campaigns/55', 'gclid' => 'click-1', 'submissionDateTime' => '2027-02-10 11:20:00+05:30', 'leadFormSubmissionFields' => [['fieldType' => 'FULL_NAME', 'fieldValue' => 'Ritu Agarwal']]];
        $this->google->leads[] = ['id' => '1000', 'campaign' => 'customers/1234567890/campaigns/55', 'gclid' => 'click-2', 'submissionDateTime' => '2027-02-10 11:45:00+05:30', 'leadFormSubmissionFields' => [['fieldType' => 'FULL_NAME', 'fieldValue' => 'Karan Shah'], ['fieldType' => 'EMAIL', 'fieldValue' => 'karan@example.com']], 'customLeadFormSubmissionFields' => [['questionText' => 'How many people are going?', 'fieldValue' => '4']]];
        $this->look();
        $this->assertEqualsCanonicalizing([['Ritu Agarwal', null], ['Karan Shah', 4]], Lead::query()->get()->map(fn (Lead $lead) => [$lead->name, $lead->adults])->all());
    }

    public function test_google_hears_about_the_booking_its_click_became(): void
    {
        $this->google->campaign('55', 'Search, Bhutan');
        $this->connected(['conversion_action' => '777']);
        $this->deliver();
        $trip = $this->bookedTrip(lead: Lead::query()->sole());
        $this->look();
        $this->assertSame([], $this->google->sent('events:ingest'), 'Nobody has paid yet.');
        app(Cashier::class)->record($trip->invoices()->first(), 25200, 'upi');
        $this->look();
        $this->look();
        $sent = $this->google->sent('events:ingest');
        $this->assertCount(1, $sent);
        $event = $sent[0]['events'][0];
        $this->assertSame(['gclid' => 'click-1'], $event['adIdentifiers']);
        $this->assertEquals([84000, 'INR', [['phoneNumber' => hash('sha256', '+915550041001')]]], [$event['conversionValue'], $event['currency'], $event['userData']['userIdentifiers']]);
        $this->assertSame([['operatingAccount' => ['accountType' => 'GOOGLE_ADS', 'accountId' => '1234567890'], 'productDestinationId' => '777']], $sent[0]['destinations']);
        // With a booking to learn from, new campaigns look for more of them.
        $this->make();
        $this->assertArrayHasKey('maximizeConversions', $this->google->made('campaign')[0]);
    }

    public function test_groups_are_replaced_and_not_added_up(): void
    {
        $this->lead(['name' => 'Asha Sen', 'phone' => '+91 55500 60001', 'email' => 'a.sha@gmail.com'])->update(['quoted_amount' => 50000, 'status' => 'itinerary_sent']);
        $this->connected();
        $this->patch(route('settings.integrations.groups', Integration::for('google_ads')), ['on' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['TravelSetu: Quoted but never booked'], array_column($this->google->sent('userLists'), 'displayName'));
        $sent = $this->google->sent('audienceMembers:ingest')[0];
        $this->assertSame([['userData' => ['userIdentifiers' => [['emailAddress' => hash('sha256', 'asha@gmail.com')], ['phoneNumber' => hash('sha256', '+915550060001')]]]]], $sent['audienceMembers']);
        $this->assertSame([], $this->google->sent('audienceMembers:removeAll'), 'The old people go only when the new ones are in.');

        $this->google->listState = 'PROCESSING';
        $this->look('2027-02-10 08:00:00');
        $this->assertSame([], $this->google->sent('audienceMembers:removeAll'));
        $this->google->listState = 'SUCCESS';
        $this->google->listSize = 20;
        $this->look('2027-02-10 09:00:00');
        $this->assertSame('2027-02-10T06:00:00Z', $this->google->sent('audienceMembers:removeAll')[0]['removeAsOfTime']);
        $this->assertSame(['small', 'Google needs at least 100 people it can find. New lists take up to two days.'], [AdAudience::query()->sole()->status, AdAudience::query()->sole()->note]);
        $this->google->listSize = 1200;
        $this->look('2027-02-11 09:00:00');
        $this->assertSame('ready', AdAudience::query()->sole()->status);

        // An ad only for them, on Google.
        $this->google->forget();
        $this->make(['audience' => ['groups' => ['quoted'], 'without' => ['next_30']]])->assertSessionHasNoErrors();
        $list = 'customers/1234567890/userLists/'.AdAudience::query()->where('group', 'quoted')->value('external_id');
        $this->assertSame([['userList' => $list]], array_values(array_filter(array_column($this->google->made('adGroupCriterion'), 'userList'))));
        $this->assertSame([['targetingDimension' => 'AUDIENCE', 'bidOnly' => false]], $this->google->made('adGroup')[0]['targetingSetting']['targetRestrictions']);
        $this->assertCount(1, array_filter($this->google->made('campaignCriterion'), fn (array $row) => isset($row['userList']) && $row['negative']));
    }
}
