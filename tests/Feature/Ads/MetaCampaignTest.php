<?php

namespace Tests\Feature\Ads;

use App\Models\Campaign;
use App\Models\CampaignStat;
use App\Models\Customer;
use App\Models\Integration;
use App\Models\PlatformCampaign;
use App\Services\Ads\AdDesk;
use App\Services\Connections\Connector;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeMeta;
use Tests\TestCase;

/** Ads that are made, paused and changed from TravelSetu, and those that were made in Ads Manager. */
class MetaCampaignTest extends TestCase
{
    private FakeMeta $meta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        agency()->update(['website' => 'https://bhutan-desk.example']);
        $this->enter(agency());
        $this->actingAs($this->owner());
        $this->meta = FakeMeta::start();
        app(Connector::class)->connect(Integration::for('meta_ads'), ConnectMetaTest::KEYS + ['instagram_id' => '3300'], $this->owner());
        agency()->putSettings(['leads' => ['privacy_url' => 'https://bhutan-desk.example/privacy']]);
        $this->meta->forget();
    }

    private function photo(): string
    {
        $path = 'agencies/'.agency()->id.'/ads/tiger.jpg';
        Storage::disk('public')->put($path, 'a photo');

        return $path;
    }

    private function form(array $data = []): array
    {
        return array_replace_recursive(['name' => 'Bhutan in spring', 'status' => 'active', 'goal' => 'Leads', 'channels' => ['facebook', 'instagram'], 'budget_kind' => 'daily', 'budget' => 1000, 'starts_on' => '2027-02-10', 'ends_on' => '2027-02-28',
            'audience' => ['locations' => ['Kolkata', 'Goa'], 'age' => '28-55', 'gender' => 'women', 'interests' => ['Trekking', 'Yak rides'], 'languages' => ['English', 'Bengali']],
            'creative' => ['headline' => 'Five nights in Bhutan', 'text' => 'Small groups, good hotels.', 'cta' => 'Get a quote', 'photo' => $this->photo(), 'tap' => 'form', 'ask' => ['travel_date', 'people'], 'destination' => 'Bhutan']], $data);
    }

    private function make(array $data = []): TestResponse
    {
        return $this->post(route('marketing.store'), $this->form($data));
    }

    private function sendGroups(): void
    {
        $this->patch(route('settings.integrations.groups', Integration::for('meta_ads')), ['on' => true])->assertRedirect()->assertSessionHasNoErrors();
    }

    private function look(string $at = '2027-02-10 06:30:00'): void
    {
        $this->travelTo($at);
        $this->post(route('marketing.look'))->assertSessionHasNoErrors();
    }

    public function test_every_part_of_the_ad_is_made_and_only_then_it_starts(): void
    {
        $this->make()->assertSessionHasNoErrors()->assertSessionHas('success', 'The ad is on its way to Meta. They look at it before it shows, which mostly takes less than a day.');

        $made = array_values(array_map(fn (array $call) => $call['path'], array_filter($this->meta->calls, fn (array $call) => $call['method'] === 'POST')));
        $this->assertSame(['act_4455/campaigns', 'act_4455/adsets', '9900/leadgen_forms', 'act_4455/adimages', 'act_4455/adcreatives', 'act_4455/ads', 'campaigns-2'], $made);
        $this->assertSame(['name' => 'Bhutan in spring', 'objective' => 'OUTCOME_LEADS', 'status' => 'PAUSED', 'buying_type' => 'AUCTION', 'special_ad_categories' => ['NONE'], 'bid_strategy' => 'LOWEST_COST_WITHOUT_CAP', 'daily_budget' => 100000], $this->meta->sent('campaigns')[0]);
        $this->assertSame([['status' => 'ACTIVE']], $this->meta->sent('campaigns-2'));

        $set = $this->meta->sent('adsets')[0];
        $this->assertSame(['LEAD_GENERATION', 'ON_AD', ['page_id' => '9900'], '2027-03-01T00:00:00+05:30'], [$set['optimization_goal'], $set['destination_type'], $set['promoted_object'], $set['end_time']]);
        $this->assertEquals([
            'geo_locations' => ['cities' => [['key' => '1041']], 'regions' => [['key' => '1735']]], 'age_min' => 28, 'age_max' => 55, 'genders' => [2], 'locales' => [1001, 45],
            'flexible_spec' => [['interests' => [['id' => '6003', 'name' => 'Trekking']]]], 'publisher_platforms' => ['facebook', 'instagram'], 'targeting_automation' => ['advantage_audience' => 0],
        ], $set['targeting']);

        $form = $this->meta->sent('leadgen_forms')[0];
        $this->assertSame(['url' => 'https://bhutan-desk.example/privacy', 'link_text' => 'How we use your details'], $form['privacy_policy']);
        $this->assertSame([['type' => 'FULL_NAME'], ['type' => 'PHONE'], ['type' => 'CUSTOM', 'key' => 'travel_date', 'label' => 'When do you want to travel?'], ['type' => 'CUSTOM', 'key' => 'people', 'label' => 'How many people are going?']], $form['questions']);
        $this->assertSame(base64_encode('a photo'), $this->meta->sent('adimages')[0]['bytes']);

        $story = $this->meta->sent('adcreatives')[0]['object_story_spec'];
        $this->assertSame(['9900', '3300', 'photo-hash', 'GET_QUOTE'], [$story['page_id'], $story['instagram_user_id'], $story['link_data']['image_hash'], $story['link_data']['call_to_action']['type']]);
        $this->assertStringStartsWith('leadgen_forms-', $story['link_data']['call_to_action']['value']['lead_gen_form_id']);

        $copy = PlatformCampaign::query()->sole();
        $this->assertSame(['review', false, 1000.0, ['Meta does not know Yak rides, so the ad runs without it.']], [$copy->status, $copy->is_practice, $copy->budget_daily, $copy->parts['remarks']]);
        $this->get(route('marketing.show', $copy->campaign))->assertOk()->assertInertia(fn ($page) => $page->where('copies.0.status', 'review')->where('copies.0.name', 'Facebook and Instagram')->where('byHand', [])->has('copies.0.link'));
    }

    public function test_a_second_try_goes_on_where_the_first_one_stopped(): void
    {
        $this->meta->refuses['adcreatives'] = [100, 'The text breaks a rule of ours.'];
        $this->make()->assertSessionHasNoErrors();
        $campaign = Campaign::query()->sole();
        $this->assertSame(['paused', 'Meta said: The text breaks a rule of ours.'], [$campaign->status, $campaign->paused_reason]);
        $this->assertSame('failed', $campaign->platforms()->sole()->status);
        $this->assertSame([], $this->meta->sent('campaigns-2'), 'Nothing was switched on.');

        $this->meta->refuses = [];
        $this->post(route('marketing.status', $campaign), ['status' => 'active'])->assertSessionHasNoErrors();
        $this->assertSame('review', $campaign->platforms()->sole()->status);
        foreach (['act_4455/campaigns', 'adsets', 'leadgen_forms', 'adimages', '/ads'] as $part) {
            $this->assertCount(1, $this->meta->sent($part), "{$part} was made twice.");
        }
        $this->assertCount(2, $this->meta->sent('adcreatives'));
    }

    public function test_a_place_meta_does_not_know_is_told_to_the_person(): void
    {
        $this->make(['audience' => ['locations' => ['Kolkata', 'Atlantis']]]);
        $this->assertStringContainsString('Meta does not know the place "Atlantis"', Campaign::query()->sole()->paused_reason);
        $this->assertSame([], $this->meta->sent('ads'));
    }

    public function test_an_ad_can_open_a_chat_or_our_page(): void
    {
        $this->make(['creative' => ['tap' => 'whatsapp', 'first_message' => 'Hi, Bhutan for two please']])->assertSessionHasNoErrors();
        $set = $this->meta->sent('adsets')[0];
        $data = $this->meta->sent('adcreatives')[0]['object_story_spec']['link_data'];
        $this->assertSame(['OUTCOME_ENGAGEMENT', 'CONVERSATIONS', 'WHATSAPP', 'WHATSAPP_MESSAGE'], [$this->meta->sent('act_4455/campaigns')[0]['objective'], $set['optimization_goal'], $set['destination_type'], $data['call_to_action']['type']]);
        $this->assertSame('Hi, Bhutan for two please', json_decode($data['page_welcome_message'], true)['text_format']['message']['autofill_message']['content']);
        $this->assertSame([], $this->meta->sent('leadgen_forms'));

        $this->meta->forget();
        app(Connector::class)->practise(Integration::for('website_form'), $this->owner());
        $this->make(['name' => 'Second', 'creative' => ['tap' => 'page', 'cta' => 'Book now']])->assertSessionHasNoErrors();
        $button = $this->meta->sent('adcreatives')[0]['object_story_spec']['link_data']['call_to_action'];
        $this->assertSame('BOOK_TRAVEL', $button['type']);
        $this->assertStringContainsString('c='.Campaign::query()->where('name', 'Second')->value('id'), $button['value']['link']);
    }

    public function test_what_a_platform_would_refuse_is_said_before(): void
    {
        $form = $this->form();
        unset($form['creative']['photo']);
        $this->post(route('marketing.store'), $form)->assertSessionHasErrors('creative.photo');
        $this->make(['budget_kind' => 'total', 'ends_on' => null])->assertSessionHasErrors('ends_on');
        $this->make(['starts_on' => '2027-02-01', 'ends_on' => '2027-02-09'])->assertSessionHasErrors('ends_on');
        $this->make(['audience' => ['groups' => ['quoted']]])->assertSessionHasErrors('audience.groups');
        agency()->putSettings(['leads' => ['privacy_url' => '']]);
        $this->make()->assertSessionHasErrors('creative.tap');
        $this->actingAs($this->personWith('marketing', 2));
        $this->make()->assertSessionHasErrors('status');
        $this->make(['status' => 'draft'])->assertSessionHasNoErrors();
        $this->assertSame([], $this->meta->calls);
    }

    public function test_pausing_and_money_happen_at_meta_first(): void
    {
        $this->make();
        $campaign = Campaign::query()->sole();
        $this->meta->forget();
        $this->post(route('marketing.status', $campaign), ['status' => 'paused'])->assertSessionHasNoErrors();
        $this->assertSame([['status' => 'PAUSED']], $this->meta->sent('campaigns-2'));
        $this->post(route('marketing.status', $campaign), ['status' => 'active']);
        $this->patch(route('marketing.update', $campaign), $this->form(['name' => 'Bhutan in May', 'budget' => 1500, 'ends_on' => '2027-03-10']))->assertSessionHasNoErrors();
        $this->assertContains(['daily_budget' => 150000], $this->meta->sent('campaigns-2'));
        $this->assertSame([['end_time' => '2027-03-11T00:00:00+05:30']], $this->meta->sent($campaign->platforms()->sole()->parts['ad_set']));
        $this->assertSame(['Bhutan in May', 1500.0, '2027-03-10', 'active'], [$campaign->refresh()->name, $campaign->budget_daily, $campaign->ends_on->toDateString(), $campaign->status]);

        // When Meta says no, nothing changes here either.
        $this->meta->refuses['POST campaigns-2'] = [100, 'Your account is restricted.'];
        $this->post(route('marketing.status', $campaign), ['status' => 'paused'])->assertSessionHasErrors('form');
        $this->patch(route('marketing.update', $campaign), $this->form(['budget' => 9000]))->assertSessionHasErrors('form');
        $this->assertSame(['active', 1500.0], [$campaign->refresh()->status, $campaign->budget_daily]);
        // Only a checker moves money.
        $this->meta->refuses = [];
        $this->actingAs($this->personWith('marketing', 2))->patch(route('marketing.update', $campaign), $this->form(['name' => 'Bhutan in May', 'budget' => 2000, 'ends_on' => '2027-03-10']))->assertSessionHasErrors('form');
    }

    public function test_what_happens_in_ads_manager_shows_up_here(): void
    {
        $this->make();
        $campaign = Campaign::query()->sole();
        $this->look();
        $this->assertSame('review', $campaign->platforms()->sole()->status);

        $this->meta->ads[0]['effective_status'] = 'ACTIVE';
        $this->meta->campaigns[0]['daily_budget'] = '120000';
        $this->meta->day('campaigns-2', '2027-02-10', 310, 2);
        $this->look('2027-02-10 07:00:00');
        $this->assertSame(['active', 1200.0, 310.0], [$campaign->platforms()->sole()->status, $campaign->fresh()->budget_daily, (float) $campaign->stats()->sum('spend')]);

        $this->meta->ads[0] = ['effective_status' => 'DISAPPROVED', 'ad_review_feedback' => ['global' => ['PERSONAL_ATTRIBUTES' => 'Do not speak about the reader.']]] + $this->meta->ads[0];
        $this->look('2027-02-10 07:30:00');
        $this->assertSame(['refused', 'Meta did not approve the ad. PERSONAL_ATTRIBUTES: Do not speak about the reader.'], [$campaign->platforms()->sole()->status, $campaign->platforms()->sole()->note]);

        $this->meta->campaigns[0]['effective_status'] = 'PAUSED';
        $this->look('2027-02-10 08:00:00');
        $this->assertSame(['paused', 'Paused in Ads Manager.'], [$campaign->fresh()->status, $campaign->fresh()->paused_reason]);
        $this->meta->campaigns[0]['effective_status'] = 'ACTIVE';
        $this->meta->ads[0]['effective_status'] = 'ACTIVE';
        $this->look('2027-02-10 08:30:00');
        $this->assertSame(['active', '2027-02-11'], [$campaign->fresh()->status, $campaign->fresh()->judged_from->toDateString()]);

        $this->meta->campaigns = $this->meta->ads = [];
        $this->look('2027-02-10 09:00:00');
        $this->assertSame(['completed', 'ended', 'It was deleted in Ads Manager.'], [$campaign->fresh()->status, $campaign->platforms()->sole()->status, $campaign->platforms()->sole()->note]);
        $this->assertSame(310.0, (float) $campaign->stats()->sum('spend'));
    }

    public function test_numbers_are_corrected_and_not_added_up(): void
    {
        $this->make();
        $this->meta->day('campaigns-2', '2027-02-10', 300, 1);
        $this->look();
        $this->meta->days = [];
        $this->meta->day('campaigns-2', '2027-02-10', 280, 2);
        $this->meta->day('campaigns-2', '2027-02-11', 50);
        $this->look('2027-02-11 06:00:00');
        $this->assertSame([[280.0, 2], [50.0, 0]], CampaignStat::query()->orderBy('date')->get()->map(fn (CampaignStat $day) => [$day->spend, $day->leads])->all());
        // By hand there is nothing to type any more.
        $this->post(route('marketing.stats', Campaign::query()->sole()), ['date' => '2027-02-10', 'spend' => 5])->assertSessionHasErrors('form');
    }

    public function test_a_campaign_that_was_planned_here_and_made_there_by_hand_is_one_campaign(): void
    {
        $campaign = Campaign::query()->create(['name' => 'Sikkim in May', 'platform' => 'facebook', 'channels' => ['facebook'], 'status' => 'active', 'budget_daily' => 700]);
        CampaignStat::query()->create(['campaign_id' => $campaign->id, 'date' => '2027-02-09', 'spend' => 999]);
        CampaignStat::query()->create(['campaign_id' => $campaign->id, 'date' => '2027-01-05', 'spend' => 111]);
        $this->meta->campaign('11', 'sikkim in MAY');
        $this->meta->day('11', '2027-02-09', 640, 2);
        $this->look();
        $this->assertSame(1, Campaign::query()->count());
        $this->assertEqualsCanonicalizing([640.0, 111.0], $campaign->stats()->get()->pluck('spend')->all(), 'Meta knows better, but only for the days it speaks of.');

        // A budget that is set on the ad sets can't be changed from here.
        $this->meta->campaigns[0]['daily_budget'] = null;
        $this->patch(route('marketing.update', $campaign), $this->form(['name' => 'Sikkim in May', 'budget' => 900, 'ends_on' => null]))->assertSessionHasNoErrors();
        $this->assertSame([['daily_budget' => 128571]], $this->meta->sent('/11') ?: $this->meta->sent('11'));
    }

    public function test_groups_go_out_as_codes_and_people_who_said_stop_come_off(): void
    {
        foreach (range(1, 3) as $i) {
            $this->lead(['name' => "Asha {$i} Sen", 'phone' => "+91 55500 6000{$i}", 'email' => "asha{$i}@example.com"])->update(['quoted_amount' => 50000, 'status' => 'itinerary_sent']);
        }
        $this->sendGroups();
        $this->assertSame(['TravelSetu: Quoted but never booked'], array_column($this->meta->sent('act_4455/customaudiences'), 'name'), 'A group without people is not sent.');
        $sent = $this->meta->sent('usersreplace')[0];
        $this->assertCount(3, $sent['payload']['data']);
        $this->assertSame(['EMAIL', 'PHONE', 'FN', 'LN'], $sent['payload']['schema']);
        $this->assertContains([hash('sha256', 'asha1@example.com'), hash('sha256', '915550060001'), hash('sha256', 'asha'), hash('sha256', 'sen')], $sent['payload']['data']);
        $this->assertStringNotContainsString('asha1', json_encode($this->meta->sent('usersreplace')));
        $this->assertStringNotContainsString('60001', json_encode($this->meta->sent('usersreplace')));

        Customer::query()->where('email', 'asha1@example.com')->update(['marketing_paused_at' => now()]);
        $this->meta->forget();
        $this->look('2027-02-11 06:00:00');
        $this->assertCount(2, $this->meta->sent('usersreplace')[0]['payload']['data']);
        $this->assertSame([], $this->meta->sent('customaudiences'), 'The list is kept, not made again.');
    }

    public function test_an_ad_for_one_group_never_runs_for_everybody(): void
    {
        $this->sendGroups();
        $this->make(['name' => 'Win them back', 'audience' => ['groups' => ['quoted'], 'without' => ['next_30']]]);
        $this->assertSame('Nobody is in the group "Quoted but never booked" yet.', Campaign::query()->sole()->paused_reason);

        $this->lead()->update(['quoted_amount' => 50000, 'status' => 'itinerary_sent']);
        $this->meta->audienceState = ['code' => 300, 'description' => 'Audience too small'];
        $this->look('2027-02-11 06:00:00');
        $this->look('2027-02-11 08:00:00');
        $this->post(route('marketing.status', Campaign::query()->sole()), ['status' => 'active']);
        $this->assertStringContainsString('is too small for an ad', Campaign::query()->sole()->paused_reason);
        $this->assertSame([], $this->meta->sent('act_4455/campaigns'));

        $this->meta->audienceState = ['code' => 200, 'description' => 'Ready'];
        $this->look('2027-02-12 06:00:00');
        $this->post(route('marketing.status', Campaign::query()->sole()), ['status' => 'active'])->assertSessionHasNoErrors();
        $who = $this->meta->sent('adsets')[0]['targeting'];
        $this->assertSame([1, 1], [count($who['custom_audiences']), count($who['excluded_custom_audiences'])]);
    }

    public function test_people_like_the_best_ones_are_looked_for(): void
    {
        $this->sendGroups();
        // Without anyone in the group it is only a wish, and the ad runs without it.
        $this->make(['name' => 'Too early', 'audience' => ['alike' => ['five_stars']]])->assertSessionHasNoErrors();
        $this->assertSame([], $this->meta->sent('adsets')[0]['targeting']['custom_audiences'] ?? []);
        $this->assertStringStartsWith('People like "Gave five stars" could not be looked for', PlatformCampaign::query()->sole()->parts['remarks'][0]);

        $trip = $this->bookedTrip();
        $trip->update(['starts_on' => '2027-01-01', 'ends_on' => '2027-01-06', 'status' => 'completed']);
        $trip->review()->create(['customer_id' => $trip->customer_id, 'rating' => 5, 'submitted_at' => now()]);
        $this->meta->forget();
        $this->make(['audience' => ['alike' => ['five_stars']]])->assertSessionHasNoErrors();
        [$people, $alike] = $this->meta->sent('customaudiences');
        $this->assertSame(['LOOKALIKE', ['ratio' => 0.01], 'TravelSetu: like Gave five stars'], [$alike['subtype'], $alike['lookalike_spec'], $alike['name']]);
        $this->assertStringStartsWith('customaudiences-', $alike['origin_audience_id']);
        $this->assertCount(1, $this->meta->sent('adsets')[0]['targeting']['custom_audiences']);
    }

    public function test_removing_a_campaign_stops_the_ad_first(): void
    {
        $this->make();
        $campaign = Campaign::query()->sole();
        $this->meta->refuses['POST campaigns-2'] = [100, 'Not now.'];
        $this->delete(route('marketing.destroy', $campaign))->assertSessionHasErrors('form');
        $this->assertNotSoftDeleted($campaign);
        $this->meta->refuses = [];
        $this->delete(route('marketing.destroy', $campaign))->assertSessionHasNoErrors();
        $this->assertSame('PAUSED', $this->meta->campaigns[0]['effective_status']);
        // It does not come back as a new one.
        $this->meta->day('campaigns-2', '2027-02-10', 300);
        $this->look();
        $this->assertSame(0, Campaign::query()->count());
        $this->assertTrue(app(AdDesk::class)->byHand($campaign) === []);
    }
}
