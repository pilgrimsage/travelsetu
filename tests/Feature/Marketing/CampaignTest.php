<?php

namespace Tests\Feature\Marketing;

use App\Models\Campaign;
use App\Models\CampaignStat;
use App\Models\Lead;
use App\Services\Marketing\AdRules;
use App\Services\Marketing\CampaignNumbers;
use App\Support\DateRange;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CampaignTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->agency('scale');
        // No ad account is connected, so a person looks after the ads and types in what they cost.
        $this->practise('whatsapp');
        $this->actingAs($this->owner());
    }

    private function form(array $data = []): array
    {
        return $data + ['name' => 'Bhutan in spring', 'status' => 'active', 'goal' => 'Leads', 'channels' => ['facebook'], 'budget_kind' => 'daily', 'budget' => 1000, 'starts_on' => '2027-02-10',
            'audience' => ['locations' => ['Kolkata'], 'age' => '25-55'], 'creative' => ['headline' => 'Five nights in Bhutan', 'text' => 'Small groups, good hotels.']];
    }

    private function spend(Campaign $campaign, float $amount, string $date = '2027-02-10'): void
    {
        $this->post(route('marketing.stats', $campaign), ['date' => $date, 'spend' => $amount, 'impressions' => 1000, 'clicks' => 50])->assertSessionHasNoErrors();
    }

    public function test_a_draft_may_be_half_done_but_a_campaign_may_not(): void
    {
        $this->post(route('marketing.store'), $this->form(['status' => 'draft', 'channels' => [], 'budget' => null, 'creative' => []]))->assertSessionHasNoErrors();
        $this->post(route('marketing.store'), $this->form(['channels' => []]))->assertSessionHasErrors('channels');
        $this->post(route('marketing.store'), $this->form(['channels' => ['tiktok']]))->assertSessionHasErrors('channels.0');
        $this->post(route('marketing.store'), $this->form(['creative' => ['headline' => 'x', 'text' => 'y', 'photo' => 'agencies/999/ads/theirs.jpg']]))->assertSessionHasErrors('creative.photo');
        $this->post(route('marketing.store'), $this->form())->assertSessionHasNoErrors();
        $this->assertSame(['draft', 'active'], Campaign::query()->orderBy('id')->pluck('status')->all());
    }

    public function test_a_photo_is_kept_with_the_agency(): void
    {
        $path = $this->postJson(route('marketing.photo'), ['photo' => UploadedFile::fake()->image('tiger.jpg', 800, 600)])->assertOk()->json('path');
        $this->assertStringContainsString('agencies/'.agency()->id.'/', $path);
        $this->post(route('marketing.store'), $this->form(['creative' => ['headline' => 'x', 'text' => 'y', 'photo' => $path]]))->assertSessionHasNoErrors();
        $this->postJson(route('marketing.photo'), ['photo' => UploadedFile::fake()->create('tiger.svg', 5, 'image/svg+xml')])->assertUnprocessable();
    }

    public function test_editing_does_not_restart_what_was_paused(): void
    {
        $this->post(route('marketing.store'), $this->form());
        $campaign = Campaign::query()->sole();
        $this->post(route('marketing.status', $campaign), ['status' => 'paused'])->assertSessionHasNoErrors();
        $this->patch(route('marketing.update', $campaign), $this->form(['name' => 'Bhutan in May']))->assertRedirect();
        $this->assertSame(['Bhutan in May', 'paused'], [$campaign->fresh()->name, $campaign->fresh()->status]);
        $this->actingAs($this->personWith('marketing', 2))->post(route('marketing.status', $campaign), ['status' => 'active'])->assertForbidden();
    }

    public function test_the_numbers_add_up(): void
    {
        $this->post(route('marketing.store'), $this->form());
        $campaign = Campaign::query()->sole();
        $this->spend($campaign, 600);
        $this->spend($campaign, 500);
        $this->spend($campaign, 400, '2027-02-09');
        $this->assertSame(2, CampaignStat::query()->count(), 'One line for each day.');
        $this->post(route('marketing.stats', $campaign), ['date' => '2027-02-11', 'spend' => 1])->assertSessionHasErrors('date');

        $this->lead(['campaign_id' => $campaign->id]);
        $this->lead(['campaign_id' => $campaign->id, 'phone' => '+91 55500 70009']);
        $numbers = app(CampaignNumbers::class)->byCampaign(DateRange::of('all'))[$campaign->id];
        $this->assertEquals([900, 2, 450], [$numbers['spend'], $numbers['leads'], $numbers['cost_per_lead']]);
        $this->get(route('marketing.show', $campaign))->assertOk();
        $this->delete(route('marketing.destroy', $campaign))->assertRedirect(route('marketing.index'));
        $this->assertSame(2, Lead::query()->count());
    }

    public function test_money_that_brings_no_leads_stops_by_itself(): void
    {
        foreach (app(AdRules::class)->switches() as $rule) {
            $this->patch(route('marketing.rule', $rule), ['enabled' => true])->assertSessionHasNoErrors();
        }
        $this->post(route('marketing.store'), $this->form());
        $campaign = Campaign::query()->sole();
        $campaign->forceFill(['created_at' => now()->subDays(10), 'starts_on' => '2027-02-01'])->save();
        foreach (['2027-02-07', '2027-02-08', '2027-02-09', '2027-02-10'] as $day) {
            $this->spend($campaign, 5000, $day);
        }
        app(AdRules::class)->run();
        $campaign->refresh();
        $this->assertSame('paused', $campaign->status);
        $this->assertNotEmpty($campaign->paused_reason);
    }

    public function test_a_viewer_sees_numbers_only(): void
    {
        $this->actingAs($this->personWith('marketing', 1))->get(route('marketing.index'))->assertOk();
        $this->get(route('marketing.export'))->assertOk();
        $this->post(route('marketing.store'), $this->form())->assertForbidden();
    }
}
