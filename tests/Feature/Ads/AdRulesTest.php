<?php

namespace Tests\Feature\Ads;

use App\Enums\LeadStatus;
use App\Enums\TripStatus;
use App\Jobs\SyncAds;
use App\Mail\NoticeMail;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Campaign;
use App\Models\CampaignStat;
use App\Models\Customer;
use App\Models\Integration;
use App\Services\Ads\AdDesk;
use App\Services\Ads\AdFailed;
use App\Services\Ads\SandboxAds;
use App\Services\Automation\ScheduledWork;
use App\Services\Marketing\AdRules;
use App\Services\Notifications\NotificationCenter;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Tests\TestCase;

/** The rules pause ads and move budgets, first in the ad account and then here, and tell people why. */
class AdRulesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->agency('scale');
        $this->practise('meta_ads');
        Mail::fake();
    }

    private function campaign(array $data = [], bool $isPosted = true): Campaign
    {
        $campaign = Campaign::query()->create($data + ['name' => 'Bhutan in spring', 'type' => 'Leads Campaign', 'platform' => 'facebook', 'channels' => ['facebook'], 'status' => 'active', 'budget_daily' => 1000, 'starts_on' => '2027-01-01', 'audience' => ['locations' => ['Kolkata']]]);
        if ($isPosted) {
            app(AdDesk::class)->launch($campaign);
            $campaign->platforms()->update(['status' => 'active']);
        }

        return $campaign->fresh();
    }

    private function spent(Campaign $campaign, float $amount, string $date = '2027-02-09', int $reported = 0): void
    {
        CampaignStat::query()->create(['campaign_id' => $campaign->id, 'date' => $date, 'spend' => $amount, 'leads' => $reported]);
    }

    private function leads(Campaign $campaign, int $count, bool $booked = false): void
    {
        foreach (range(1, $count) as $i) {
            $lead = $this->lead(['campaign_id' => $campaign->id]);
            $booked && $lead->update(['status' => LeadStatus::Won, 'won_at' => now(), 'booked_amount' => 80000]);
        }
    }

    private function look(): void
    {
        app(AdRules::class)->run();
    }

    private function switchOn(string $key, array $config = []): void
    {
        $rule = Automation::query()->where('key', $key)->sole();
        $rule->update(['enabled' => true, 'config' => $config + $rule->config]);
    }

    /** @return array<int, string> */
    private function mails(): array
    {
        return Mail::queued(NoticeMail::class)->map(fn (NoticeMail $mail) => $mail->envelope()->subject)->values()->all();
    }

    public function test_an_ad_with_dear_leads_is_paused_and_the_owner_reads_why(): void
    {
        $campaign = $this->campaign();
        $this->leads($campaign, 3);
        $this->spent($campaign, 3000);
        $this->look();

        $campaign->refresh();
        $this->assertSame(['paused', 'A lead cost ₹1,000 in the last 7 days, and your limit is ₹800.'], [$campaign->status, $campaign->paused_reason]);
        $this->assertSame('paused', $campaign->platforms()->sole()->status);
        $this->assertSame(['Bhutan in spring was paused'], $this->mails());
        $bell = app(NotificationCenter::class)->for($this->personWith('marketing', 1));
        $this->assertSame(['A rule looked after Bhutan in spring'], $bell->pluck('title')->all());
        $this->assertStringContainsString('your limit is ₹800', $bell[0]['text']);

        $this->look();
        $this->assertCount(1, $this->mails());
    }

    public function test_only_the_last_days_count_and_a_few_leads_are_no_proof(): void
    {
        $old = $this->campaign(['name' => 'Old costs']);
        $this->spent($old, 50000, '2027-02-03');
        $few = $this->campaign(['name' => 'Two leads so far']);
        $this->leads($few, 2);
        $this->spent($few, 2300);
        $counted = $this->campaign(['name' => 'Counted by Meta']);
        $this->spent($counted, 5000, reported: 10);
        $this->look();
        $this->assertSame(['active', 'active', 'active'], Campaign::query()->orderBy('id')->pluck('status')->all());

        // The money for three leads at the limit is gone, and there are still only two.
        $this->spent($few, 100, '2027-02-10');
        $this->look();
        $this->assertSame('It spent ₹2,400 in the last 7 days and brought 2 leads.', $few->fresh()->paused_reason);
    }

    public function test_what_was_spent_before_a_person_switched_it_on_again_does_not_count(): void
    {
        $campaign = $this->campaign();
        $this->spent($campaign, 9000);
        $this->look();
        app(AdDesk::class)->resume($campaign->refresh());
        $this->look();
        $this->travelTo('2027-02-11 06:00:00');
        $this->look();
        $this->assertSame('active', $campaign->fresh()->status);

        $this->spent($campaign, 2500, '2027-02-11');
        $this->look();
        $this->assertSame('paused', $campaign->fresh()->status);
    }

    public function test_a_winner_gets_more_money_but_never_above_the_ceiling(): void
    {
        $winner = $this->campaign();
        $this->leads($winner, 5, booked: true);
        $this->look();
        $this->assertSame([1200.0, 1200.0], [$winner->fresh()->budget_daily, $winner->platforms()->sole()->budget_daily]);
        $this->assertSame(['The budget of Bhutan in spring went up'], $this->mails());

        // Once in 14 days, however good the days are.
        $this->travelTo('2027-02-20 06:00:00');
        $this->leads($winner, 5, booked: true);
        $this->look();
        $this->assertSame(1200.0, $winner->fresh()->budget_daily);
        $this->travelTo('2027-02-25 06:00:00');
        $this->look();
        $this->assertSame(1440.0, $winner->fresh()->budget_daily);
        $this->assertSame(2, Automation::query()->where('key', 'raise_winner')->value('runs'));
    }

    public function test_the_ceiling_is_for_one_day(): void
    {
        $near = $this->campaign(['budget_daily' => 2900]);
        $top = $this->campaign(['budget_daily' => 3000]);
        // Ten days, so at most 30,000 in all.
        $total = $this->campaign(['budget_daily' => null, 'budget_total' => 28000, 'starts_on' => '2027-02-06', 'ends_on' => '2027-02-15']);
        foreach ([$near, $top, $total] as $campaign) {
            $this->leads($campaign, 5, booked: true);
        }
        $this->look();
        $this->assertSame([3000.0, 3000.0, 30000.0], [$near->fresh()->budget_daily, $top->fresh()->budget_daily, $total->fresh()->budget_total]);
        $this->assertCount(2, $this->mails());
    }

    public function test_money_without_a_booking_comes_with_a_better_idea(): void
    {
        $campaign = $this->campaign();
        $this->leads($campaign, 20);
        $this->spent($campaign, 10000);
        foreach (['Pune', 'Pune', 'Delhi', 'Kolkata', 'Kolkata', 'Kolkata'] as $city) {
            $trip = $this->bookedTrip();
            $trip->update(['status' => TripStatus::Preparing]);
            Customer::query()->whereKey($trip->customer_id)->update(['city' => $city]);
        }
        $this->look();
        $this->assertSame('active', $campaign->fresh()->status, 'This rule is off until somebody wants it.');

        $this->switchOn('pause_no_booking');
        $this->look();
        $this->assertSame('It spent ₹10,000 and nobody booked.', $campaign->fresh()->paused_reason);
        $detail = AutomationRun::query()->whereHas('automation', fn ($q) => $q->where('key', 'pause_no_booking'))->sole()->detail;
        $this->assertStringContainsString('Most of your other bookings come from Pune and Delhi. Try it there.', $detail);
    }

    public function test_when_the_ad_account_says_no_the_ad_stays_on_and_people_hear_it_once_a_day(): void
    {
        $campaign = $this->campaign();
        $this->spent($campaign, 9000);
        $this->partialMock(SandboxAds::class, fn (MockInterface $mock) => $mock->shouldReceive('pause')->andThrow(new AdFailed('Meta asks you to sign in again.')));
        $this->look();
        $this->look();
        $this->assertSame(['active', null], [$campaign->fresh()->status, $campaign->fresh()->paused_reason]);
        $this->assertSame('active', $campaign->platforms()->sole()->status);
        $this->assertSame(['A rule could not change Bhutan in spring'], $this->mails());
        Mail::queued(NoticeMail::class)->first()->assertSeeInText('The ad still runs. Meta asks you to sign in again.');
        $this->assertSame('urgent', app(NotificationCenter::class)->for($this->owner())->firstWhere('group', 'Ads')['tone']);

        $this->travelTo('2027-02-11 06:00:00');
        $this->look();
        $this->assertCount(2, $this->mails());
        $this->forgetMock(SandboxAds::class);
        $this->look();
        $this->assertSame('paused', $campaign->fresh()->status);
    }

    public function test_where_no_account_is_connected_a_person_is_asked_to_do_it(): void
    {
        $campaign = $this->campaign(['channels' => ['facebook', 'tiktok']]);
        $this->spent($campaign, 9000);
        $this->look();
        Mail::queued(NoticeMail::class)->sole()->assertSeeInText('No ad account is connected for TikTok, so pause it there yourself.');
    }

    public function test_a_rule_that_is_off_or_not_in_the_plan_does_nothing(): void
    {
        $campaign = $this->campaign();
        $this->spent($campaign, 9000);
        Automation::query()->where('key', 'pause_costly')->update(['enabled' => false]);
        $this->look();
        $this->assertSame('active', $campaign->fresh()->status);

        $this->switchOn('pause_costly');
        $this->onPlan('starter');
        $this->look();
        $this->assertSame('active', $campaign->fresh()->status);

        // Growth pauses, but only Scale moves money by itself.
        $this->onPlan('growth');
        $winner = $this->campaign(['name' => 'A winner']);
        $this->leads($winner, 5, booked: true);
        $this->look();
        $this->assertSame(['paused', 1000.0], [$campaign->fresh()->status, $winner->fresh()->budget_daily]);
    }

    public function test_the_ads_are_looked_at_twice_an_hour(): void
    {
        Queue::fake();
        $work = fn () => app(ScheduledWork::class)->everyFiveMinutes();
        foreach (range(0, 11) as $i) {
            $this->travelTo(now()->addMinutes(5));
            $work();
        }
        Queue::assertPushed(SyncAds::class, 2);
    }

    public function test_nobody_looks_when_there_is_nothing_to_look_at(): void
    {
        Queue::fake();
        Integration::query()->where('provider', 'meta_ads')->update(['status' => 'disconnected']);
        app(ScheduledWork::class)->everyFiveMinutes();
        Queue::assertNotPushed(SyncAds::class);

        // A campaign that somebody looks after by hand is still judged.
        $this->campaign(isPosted: false);
        app(ScheduledWork::class)->everyFiveMinutes();
        Queue::assertPushed(SyncAds::class, 1);
    }
}
