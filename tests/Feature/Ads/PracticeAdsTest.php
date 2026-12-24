<?php

namespace Tests\Feature\Ads;

use App\Jobs\SyncAds;
use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\Message;
use App\Models\PlatformCampaign;
use App\Services\Automation\ScheduledWork;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Everything about ads can be tried without an ad account and without money. */
class PracticeAdsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->agency('scale');
        $this->practise('meta_ads', 'google_ads', 'whatsapp', 'website_form');
        $this->actingAs($this->owner());
    }

    private function make(array $data = []): Campaign
    {
        $photo = 'agencies/'.agency()->id.'/ads/tiger.jpg';
        Storage::disk('public')->put($photo, 'a photo');
        $this->post(route('marketing.store'), array_replace_recursive(['name' => 'Bhutan in spring', 'status' => 'active', 'goal' => 'Leads', 'channels' => ['facebook', 'google'], 'budget_kind' => 'daily', 'budget' => 1000, 'starts_on' => '2027-02-10', 'ends_on' => '2027-03-10',
            'audience' => ['locations' => ['Kolkata'], 'age' => '25-55'],
            'creative' => ['headline' => 'Five nights in Bhutan', 'text' => 'Small groups, good hotels.', 'photo' => $photo, 'tap' => 'form', 'destination' => 'Bhutan', 'keywords' => ['bhutan tour package'], 'headlines' => ['Bhutan tours', 'Five nights', 'Small groups'], 'texts' => ['Good hotels.', 'Get a price today.']]], $data))->assertRedirect()->assertSessionHasNoErrors();

        return Campaign::query()->latest('id')->firstOrFail();
    }

    private function look(string $at): void
    {
        $this->travelTo($at);
        $this->post(route('marketing.look'))->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_an_ad_is_looked_at_then_shows_then_brings_a_lead(): void
    {
        $campaign = $this->make();
        $this->assertSame('The campaign is on. You are practising, so nothing is posted and nothing is paid.', session('success'));
        $this->get(route('marketing.show', $campaign))->assertInertia(fn ($page) => $page->where('verdict.text', 'What it costs comes in by itself. Then this page works out what a lead and a booking cost you.'));
        $this->assertSame([['google_ads', 'review', 500.0], ['meta_ads', 'review', 500.0]], $campaign->platforms()->orderBy('provider')->get()->map(fn (PlatformCampaign $copy) => [$copy->provider, $copy->status, $copy->budget_daily])->all(), 'Each ad account gets its share of the budget.');
        $this->post(route('marketing.practice-lead', $campaign))->assertSessionHasErrors('form');

        $this->look('2027-02-10 06:15:00');
        $this->assertSame(['active', 'active'], $campaign->platforms()->pluck('status')->all());
        $this->look('2027-02-10 12:00:00');
        $spend = (float) $campaign->stats()->sum('spend');
        $this->assertGreaterThan(500, $spend);
        $this->assertLessThanOrEqual(1000, $spend);
        // Looking twice does not cost twice.
        $this->look('2027-02-10 12:00:30');
        $this->assertEqualsWithDelta($spend, (float) $campaign->stats()->sum('spend'), 1);

        $this->post(route('marketing.practice-lead', $campaign))->assertSessionHasNoErrors();
        $lead = Lead::query()->sole();
        $this->assertSame([$campaign->id, 'Bhutan', 2, '2027-04-26', true], [$lead->campaign_id, $lead->destination, $lead->adults, $lead->travel_date->toDateString(), $lead->ad_trace['is_practice']]);
        $this->assertSame(1, Message::query()->where('direction', 'out')->count(), 'It gets the first message, in practice too.');
        $this->look('2027-02-10 12:30:00');
        $this->get(route('marketing.show', $campaign))->assertOk()->assertInertia(fn ($page) => $page->where('numbers.leads', 1)->has('copies', 2)->where('copies.0.is_practice', true)->where('copies', fn ($copies) => $copies->pluck('name')->sort()->values()->all() === ['Facebook', 'Google'])->where('byHand', []));
        $this->get(route('marketing.index'))->assertOk()->assertInertia(fn ($page) => $page->has('accounts', 2)->where('campaigns.0.leads', 1));
    }

    public function test_a_practice_lead_never_gets_a_real_message(): void
    {
        $campaign = $this->make();
        $this->look('2027-02-10 06:15:00');
        Integration::for('whatsapp')->update(['status' => 'connected', 'credentials' => ['phone_number_id' => '1', 'access_token' => 'x', 'app_secret' => 'y']]);
        // A real request would fail this test.
        $this->post(route('marketing.practice-lead', $campaign))->assertSessionHasNoErrors();
        $this->assertSame([1, 0], [Lead::query()->count(), Message::query()->count()]);
    }

    public function test_a_channel_without_an_account_stays_the_work_of_a_person(): void
    {
        $this->post(route('settings.integrations.connect', Integration::for('tiktok')), ['practise' => true])->assertSessionHasNoErrors();
        $campaign = $this->make(['channels' => ['facebook', 'tiktok']]);
        $this->get(route('marketing.show', $campaign))->assertInertia(fn ($page) => $page->where('byHand', ['tiktok']));
        // So its numbers may still be typed in, and only those.
        $this->post(route('marketing.stats', $campaign), ['date' => '2027-02-10', 'spend' => 300])->assertSessionHasNoErrors();
        $this->look('2027-02-10 12:00:00');
        $this->look('2027-02-10 12:30:00');
        $this->assertSame(300.0, (float) $campaign->stats()->whereNull('platform_campaign_id')->sum('spend'));
        $this->assertGreaterThan(300, (float) $campaign->stats()->sum('spend'));
    }

    public function test_pausing_editing_and_a_finished_campaign(): void
    {
        $campaign = $this->make();
        $this->look('2027-02-10 06:15:00');
        $this->patch(route('marketing.update', $campaign), ['name' => 'Bhutan in May', 'status' => 'active', 'goal' => 'Leads', 'channels' => ['facebook', 'google'], 'budget_kind' => 'daily', 'budget' => 1600, 'starts_on' => '2027-02-10', 'ends_on' => '2027-02-11', 'creative' => ['headline' => 'Another text']])->assertRedirect()->assertSessionHasNoErrors();
        $campaign->refresh();
        $this->assertSame(['Bhutan in May', 1600.0, 'Five nights in Bhutan'], [$campaign->name, $campaign->budget_daily, $campaign->creative['headline']], 'The text of a running ad stays.');
        $this->assertSame([800.0, 800.0], $campaign->platforms()->get()->pluck('budget_daily')->all());
        $this->patch(route('marketing.update', $campaign), ['name' => 'Bhutan in May', 'status' => 'active', 'goal' => 'Leads', 'channels' => ['facebook', 'google'], 'budget_kind' => 'daily', 'budget' => null, 'starts_on' => '2027-02-10', 'ends_on' => '2027-02-11'])->assertSessionHasErrors('form');
        $this->assertSame(1600.0, $campaign->fresh()->budget_daily, 'The ad accounts would go on with the old budget.');
        $this->post(route('marketing.status', $campaign), ['status' => 'paused'])->assertSessionHasNoErrors();
        $this->look('2027-02-10 12:00:00');
        $this->assertSame([0.0, 'paused'], [(float) $campaign->stats()->sum('spend'), $campaign->fresh()->status]);
        $this->post(route('marketing.status', $campaign), ['status' => 'active']);
        $this->look('2027-02-12 06:00:00');
        $this->assertSame('completed', $campaign->fresh()->status, 'Its end date has passed.');
        $this->post(route('marketing.status', $campaign), ['status' => 'active'])->assertSessionHasErrors('form');
    }

    public function test_the_accounts_are_looked_at_twice_an_hour(): void
    {
        Queue::fake([SyncAds::class]);
        app(ScheduledWork::class)->everyFiveMinutes();
        app(ScheduledWork::class)->everyFiveMinutes();
        Queue::assertPushed(SyncAds::class, 1);
        $this->travel(30)->minutes();
        app(ScheduledWork::class)->everyFiveMinutes();
        Queue::assertPushed(SyncAds::class, 2);
        $this->onPlan('starter');
        $this->travel(30)->minutes();
        app(ScheduledWork::class)->everyFiveMinutes();
        Queue::assertPushed(SyncAds::class, 2);
    }

    public function test_only_people_with_the_right_move_money(): void
    {
        $maker = $this->personWith('marketing', 2);
        $campaign = $this->make();
        $this->actingAs($maker);
        $this->post(route('marketing.status', $campaign), ['status' => 'active'])->assertForbidden();
        $this->post(route('marketing.post', $campaign))->assertForbidden();
        $this->actingAs($this->personWith('marketing', 1))->post(route('marketing.look'))->assertForbidden();
        $this->assertFalse(ActivityLog::query()->where('action', 'campaign.active')->exists());
    }
}
