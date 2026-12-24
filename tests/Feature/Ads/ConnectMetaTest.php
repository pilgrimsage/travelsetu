<?php

namespace Tests\Feature\Ads;

use App\Models\Campaign;
use App\Models\CampaignStat;
use App\Models\Integration;
use App\Models\PlatformCampaign;
use App\Services\Ads\AdDesk;
use App\Services\Connections\Connector;
use App\Services\Notifications\NotificationCenter;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeMeta;
use Tests\TestCase;

/** An agency types in the keys of its own Meta account. */
class ConnectMetaTest extends TestCase
{
    public const KEYS = ['ad_account_id' => '4455', 'page_id' => '9900', 'access_token' => 'system-token', 'app_secret' => 'ads-secret'];

    private FakeMeta $meta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->actingAs($this->owner());
        $this->meta = FakeMeta::start();
    }

    private function connect(array $data = []): TestResponse
    {
        return $this->post(route('settings.integrations.connect', Integration::for('meta_ads')), $data + self::KEYS);
    }

    public function test_the_keys_are_tried_and_leads_are_asked_for_before_anything_is_saved(): void
    {
        $this->connect(['ad_account_id' => 'act_4455'])->assertSessionHasNoErrors();
        $account = Integration::for('meta_ads');
        $this->assertSame(['connected', 'Bhutan Desk', 'INR'], [$account->status, $account->config['account_name'], $account->config['currency']]);
        $this->assertSame(['act_4455', 'system-token'], [$this->meta->calls[0]['path'], $this->meta->calls[0]['token']]);
        $listen = collect($this->meta->calls)->firstWhere('path', '9900/subscribed_apps');
        $this->assertSame([['subscribed_fields' => 'leadgen'], 'page-token'], [$listen['data'], $listen['token']]);
        // Nothing secret on the page.
        $this->get(route('settings.show', 'marketing'))->assertOk()->assertSee('Bhutan Desk')->assertDontSee('system-token')->assertDontSee('ads-secret');
    }

    public function test_the_first_look_brings_the_campaigns_and_three_months_of_numbers(): void
    {
        $this->meta->campaign('11', 'Sikkim in May');
        $this->meta->campaign('12', 'Long gone', ['effective_status' => 'PAUSED']);
        $this->meta->campaign('13', 'Paused last week', ['effective_status' => 'PAUSED', 'daily_budget' => null, 'lifetime_budget' => '900000', 'stop_time' => '2027-03-01T00:00:00+0530']);
        $this->meta->day('11', '2026-11-20', 400, 2);
        $this->meta->day('11', '2027-02-10', 650.5, 3, 1);
        $this->meta->day('13', '2027-02-01', 1000);
        $this->connect()->assertSessionHasNoErrors();

        [$sikkim, $paused] = Campaign::query()->orderBy('name', 'desc')->get();
        $this->assertSame(['Sikkim in May', 'active', ['facebook', 'instagram'], 1000.0, '2027-01-15', '2027-02-11'], [$sikkim->name, $sikkim->status, $sikkim->channels, $sikkim->budget_daily, $sikkim->starts_on->toDateString(), $sikkim->judged_from->toDateString()]);
        // Meta's end is the first moment after the last day.
        $this->assertSame(['paused', 9000.0, '2027-02-28'], [$paused->status, $paused->budget_total, $paused->ends_on->toDateString()]);
        $this->assertSame([[400.0, 2], [650.5, 4]], $sikkim->stats()->orderBy('date')->get()->map(fn (CampaignStat $day) => [$day->spend, $day->leads])->all());
        $this->assertSame(2, Campaign::query()->count(), 'What stands still and costs nothing stays at Meta.');

        // The next look knows them again.
        $this->meta->day('13', '2027-02-08', 50);
        $this->post(route('marketing.look'))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([2, 1050.0], [Campaign::query()->count(), (float) $paused->stats()->sum('spend')]);
    }

    public function test_an_account_in_another_currency_is_refused_in_words(): void
    {
        $this->meta->account['currency'] = 'USD';
        $this->connect()->assertSessionHasErrors('form');
        $this->assertStringContainsString('counts in USD and your agency in INR', session('errors')->first('form'));
        $this->assertSame(['disconnected', null], [Integration::for('meta_ads')->status, Integration::for('meta_ads')->credentials]);
    }

    public function test_what_meta_says_is_shown(): void
    {
        $this->meta->refuses['GET act_4455'] = [190, 'Your session has ended. Make a new token.'];
        $this->connect()->assertSessionHasErrors(['form' => 'Meta said: Your session has ended. Make a new token.']);
        unset($this->meta->refuses['GET act_4455']);
        $this->meta->account['account_status'] = 2;
        $this->connect()->assertSessionHasErrors('form');
        $this->connect(['page_id' => 'my page'])->assertSessionHasErrors('page_id');
        $this->connect(['access_token' => ''])->assertSessionHasErrors('access_token');
    }

    public function test_one_ad_account_belongs_to_one_agency(): void
    {
        $this->connect()->assertSessionHasNoErrors();
        $this->agency();
        $this->actingAs($this->owner());
        $this->connect(['page_id' => '9901'])->assertSessionHasErrors('form');
        $this->connect(['ad_account_id' => '4456'])->assertSessionHasErrors('form');
        $this->connect(['ad_account_id' => '4456', 'page_id' => '9901'])->assertSessionHasNoErrors();
    }

    public function test_practice_never_mixes_with_real_money(): void
    {
        $this->post(route('settings.integrations.connect', Integration::for('meta_ads')), ['practise' => true])->assertSessionHasNoErrors();
        $campaign = Campaign::query()->create(['name' => 'Tried out', 'platform' => 'facebook', 'channels' => ['facebook'], 'status' => 'active', 'budget_daily' => 500]);
        app(AdDesk::class)->launch($campaign);
        CampaignStat::query()->create(['campaign_id' => $campaign->id, 'platform_campaign_id' => $campaign->platforms()->sole()->id, 'date' => '2027-02-10', 'spend' => 99]);
        $this->assertSame([], $this->meta->calls);

        $this->connect()->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 'draft'], [PlatformCampaign::query()->count(), CampaignStat::query()->count(), $campaign->fresh()->status]);
    }

    public function test_keys_that_stop_working_are_noticed_and_told(): void
    {
        $this->connect()->assertSessionHasNoErrors();
        $this->meta->refuses['act_4455'] = [190, 'Your session has ended.'];
        $this->travelTo('2027-02-10 07:00:00');
        $this->post(route('marketing.look'))->assertSessionHasNoErrors();
        $this->assertSame(['error', 'Meta said: Your session has ended.'], [Integration::for('meta_ads')->status, Integration::for('meta_ads')->last_error]);
        $notice = app(NotificationCenter::class)->for($this->owner())->firstWhere('title', 'Meta Ads (Facebook and Instagram) stopped working');
        $this->assertSame(route('settings.show', 'marketing'), $notice['url']);

        // New keys for the same account go on where the old ones stopped.
        $this->meta->refuses = [];
        $seen = Integration::for('meta_ads')->config['synced_at'];
        $this->connect(['access_token' => 'new-token'])->assertSessionHasNoErrors();
        $this->assertGreaterThan($seen, Integration::for('meta_ads')->config['synced_at']);
    }

    public function test_a_busy_meta_is_only_news_when_it_lasts(): void
    {
        $this->connect()->assertSessionHasNoErrors();
        $this->meta->refuses['campaigns'] = [17, 'User request limit reached'];
        $this->travelTo('2027-02-10 11:00:00');
        $this->post(route('marketing.look'));
        $this->assertSame(['connected', null], [Integration::for('meta_ads')->status, Integration::for('meta_ads')->last_error]);
        $this->travelTo('2027-02-10 12:30:00');
        $this->post(route('marketing.look'));
        $this->assertSame(['connected', 'Meta said: User request limit reached'], [Integration::for('meta_ads')->status, Integration::for('meta_ads')->last_error]);
        $this->meta->refuses = [];
        $this->post(route('marketing.look'));
        $this->assertNull(Integration::for('meta_ads')->last_error);
    }

    public function test_the_page_keeps_telling_messenger_too(): void
    {
        app(Connector::class)->connect(Integration::for('facebook'), ['page_id' => '9900', 'access_token' => 'page-token', 'app_secret' => 'ads-secret'], $this->owner());
        $this->meta->forget();
        $this->connect()->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['messages', 'message_deliveries', 'messaging_referrals', 'leadgen'], explode(',', $this->meta->sent('9900/subscribed_apps')[0]['subscribed_fields']));
    }

    public function test_a_small_plan_has_no_ad_account(): void
    {
        $this->onPlan('starter');
        $this->connect()->assertSessionHasErrors('form');
        $this->assertSame([], $this->meta->calls);
    }
}
