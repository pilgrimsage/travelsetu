<?php

namespace Tests\Feature\Marketing;

use App\Enums\Channel;
use App\Mail\NoticeMail;
use App\Models\Automation;
use App\Models\Campaign;
use App\Models\CampaignStat;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Task;
use App\Models\User;
use App\Services\Leads\FormEnquiry;
use App\Services\Leads\LeadImporter;
use App\Services\Marketing\AdRules;
use App\Services\Messaging\Inbound;
use App\Services\Notifications\NotificationCenter;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Rules an agency makes itself: when a lead mentions a honeymoon, label it and give it to Arjun. */
class OwnRulesTest extends TestCase
{
    private User $arjun;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->practise('whatsapp', 'website_form');
        $this->arjun = $this->member('sales_agent');
        $this->actingAs($this->owner());
        Mail::fake();
    }

    private function rule(array $if, array $then, string $about = 'lead'): Automation
    {
        $this->post(route('rules.store'), ['about' => $about, 'if' => $if, 'then' => $then])->assertSessionHasNoErrors();

        return Automation::query()->where('is_own', true)->latest('id')->firstOrFail();
    }

    private function form(array $data = []): Lead
    {
        return app(FormEnquiry::class)->receive($data + ['name' => 'Priya Nair', 'phone' => '+91 55500 '.random_int(20000, 99999)])->fresh();
    }

    private function write(string $text, string $from = '915550070001'): Lead
    {
        return app(Inbound::class)->receive(Channel::WhatsApp, $from, 'Priya Nair', $text)->conversation->lead->fresh();
    }

    public function test_a_lead_that_mentions_a_honeymoon_gets_a_label_and_the_right_person(): void
    {
        $rule = $this->rule([['is' => 'says', 'words' => ' honeymoon ,, anniversary ']], [['do' => 'assign', 'person' => $this->arjun->id], ['do' => 'label', 'label' => 'Honeymoon']]);
        $this->assertSame(['A lead mentions "honeymoon" or "anniversary"', "Put the label Honeymoon on it and give it to {$this->arjun->name}"], [$rule->words('when'), $rule->words('then')]);

        $lead = $this->write('Hi, we want a HONEYMOONERS package');
        $this->assertSame([$this->arjun->id, ['Honeymoon']], [$lead->assigned_to, $lead->labels]);
        $this->assertSame(1, $rule->fresh()->runs);
        $this->assertStringContainsString('It got the label Honeymoon.', $lead->events()->where('title', 'like', 'Your rule%')->sole()->body);

        $other = $this->write('Six friends, a week in Goa', '915550070002');
        $this->assertSame([], $other->labels);
        $this->get(route('leads.index', ['label' => 'Honeymoon']))->assertOk()->assertInertia(fn ($page) => $page->has('leads.data', 1)->where('options.labels', ['Honeymoon']));
    }

    public function test_a_rule_acts_once_for_a_lead(): void
    {
        $rule = $this->rule([['is' => 'says', 'words' => 'visa']], [['do' => 'tell', 'person' => $this->arjun->id]]);
        $this->write('Do I need a visa?');
        $this->write('And how long does the visa take?');
        $this->assertSame([1, 1], [Task::query()->count(), $rule->fresh()->runs]);
        Mail::assertQueued(NoticeMail::class, fn (NoticeMail $mail) => $mail->hasTo($this->arjun->email) && $mail->envelope()->subject === 'Look at Priya Nair');
        $bell = app(NotificationCenter::class);
        $this->assertSame(1, $bell->for($this->arjun)->where('title', 'Look at Priya Nair')->count());
        $this->assertSame(0, $bell->for($this->owner())->where('title', 'Look at Priya Nair')->count());
    }

    public function test_every_condition_has_to_be_true(): void
    {
        $this->rule([['is' => 'place', 'place' => 'Bhutan, Sikkim'], ['is' => 'worth', 'amount' => 100000], ['is' => 'people', 'count' => 4]], [['do' => 'label', 'label' => 'Big Bhutan']]);
        $small = $this->form(['destination' => 'Bhutan', 'adults' => 2, 'budget_per_person' => 60000]);
        $cheap = $this->form(['destination' => 'East Sikkim', 'adults' => 4, 'budget_per_person' => 20000]);
        $big = $this->form(['destination' => 'East Sikkim', 'adults' => 4, 'budget_per_person' => 30000]);
        $this->assertSame([false, false, true], array_map(fn (Lead $lead) => $lead->hasLabel('Big Bhutan'), [$small, $cheap, $big]));

        // The rest of the group turns up later.
        $this->patch(route('leads.update', $small), ['name' => $small->name, 'phone' => $small->phone, 'channel' => 'website', 'destination' => 'Bhutan', 'adults' => 5, 'budget_per_person' => 60000])->assertSessionHasNoErrors();
        $this->assertTrue($small->fresh()->hasLabel('Big Bhutan'));
    }

    public function test_the_channel_the_campaign_and_the_date_count_too(): void
    {
        $campaign = Campaign::query()->create(['name' => 'Bhutan in spring', 'platform' => 'facebook', 'channels' => ['facebook'], 'status' => 'active']);
        $this->rule([['is' => 'campaign', 'campaign' => $campaign->id]], [['do' => 'label', 'label' => 'From the ad']]);
        $this->rule([['is' => 'channel', 'channel' => 'whatsapp']], [['do' => 'label', 'label' => 'Chat']]);
        $this->rule([['is' => 'soon', 'days' => 30]], [['do' => 'label', 'label' => 'urgent']]);

        $lead = app(FormEnquiry::class)->receive(['name' => 'Karan', 'phone' => '+91 55500 71111', 'travel_date' => '2027-03-12'], $campaign)->fresh();
        $this->assertEqualsCanonicalizing(['From the ad', 'urgent'], $lead->labels);
        $this->assertSame(['Chat'], $this->write('Hello')->labels);
        $this->assertSame([], $this->form(['travel_date' => '2027-03-13'])->labels);
    }

    public function test_a_rule_can_keep_ai_out_of_a_chat(): void
    {
        $this->rule([['is' => 'says', 'words' => 'complaint, refund']], [['do' => 'stop']]);
        $lead = $this->write('I have a complaint about my last trip');
        $this->assertTrue($lead->automationPaused());
        $this->assertTrue($lead->needs_human);
        $this->assertSame(0, Message::query()->where('author', 'ai')->count(), 'The rule comes before the answer.');
        $this->assertGreaterThan(0, tap($this->write('Hi, a week in Sikkim please', '915550070002'), fn () => null)->conversations()->first()->messages()->where('author', 'ai')->count());
    }

    public function test_what_ai_reads_in_a_chat_can_make_a_rule_fit(): void
    {
        $this->rule([['is' => 'people', 'count' => 6]], [['do' => 'label', 'label' => 'Group']]);
        $this->assertSame(['Group'], $this->write('We are 8 adults and want to see Bhutan in May')->labels);
    }

    public function test_a_message_goes_out_with_the_name_in_it(): void
    {
        $this->rule([['is' => 'place', 'place' => 'Bhutan']], [['do' => 'message', 'text' => 'Hi {name}, {place} is our home ground.']]);
        $lead = $this->form(['name' => 'Priya Nair', 'destination' => 'Bhutan']);
        $this->assertSame(1, Message::query()->where('body', 'Hi Priya, Bhutan is our home ground.')->count());

        // Somebody who asked us to stop gets nothing from any rule.
        $quiet = $this->lead(['destination' => 'Goa', 'automation' => ['paused' => true, 'reason' => 'They asked us to stop']]);
        $this->patch(route('leads.update', $quiet), ['name' => $quiet->name, 'phone' => $quiet->phone, 'channel' => 'whatsapp', 'destination' => 'Bhutan'])->assertSessionHasNoErrors();
        $this->assertSame(1, Message::query()->where('body', 'like', '%our home ground.')->count());
        $this->assertTrue($lead->is($lead));
    }

    public function test_a_list_that_is_read_in_sets_nothing_off(): void
    {
        $this->rule([['is' => 'place', 'place' => 'Bhutan']], [['do' => 'message', 'text' => 'Hi {name}']]);
        app(LeadImporter::class)->import([['name' => 'Karan', 'phone' => '+91 55500 71111', 'channel' => 'phone', 'destination' => 'Bhutan']], null, false);
        $this->assertSame([1, 0], [Lead::query()->count(), Message::query()->count()]);
    }

    public function test_someone_who_left_does_not_break_the_rule(): void
    {
        $rule = $this->rule([['is' => 'says', 'words' => 'honeymoon']], [['do' => 'label', 'label' => 'Honeymoon'], ['do' => 'assign', 'person' => $this->arjun->id]]);
        $this->arjun->update(['is_active' => false]);
        $lead = $this->write('Our honeymoon');
        $this->assertTrue($lead->hasLabel('Honeymoon'));
        $this->assertNotSame($this->arjun->id, $lead->assigned_to);
        $this->assertStringContainsString('has left', $rule->history()->sole()->detail);
    }

    public function test_a_campaign_rule_lowers_a_budget_and_tells_someone_once_in_a_while(): void
    {
        $this->onPlan('scale');
        $marketer = $this->member('marketing');
        $this->rule([['is' => 'lead_cost', 'amount' => 300, 'days' => 7], ['is' => 'leads', 'count' => 5, 'days' => 7]], [['do' => 'tell', 'person' => $marketer->id], ['do' => 'lower', 'percent' => 25]], 'campaign');
        $campaign = Campaign::query()->create(['name' => 'Bhutan in spring', 'platform' => 'tiktok', 'channels' => ['tiktok'], 'status' => 'active', 'budget_daily' => 1000]);
        CampaignStat::query()->create(['campaign_id' => $campaign->id, 'date' => '2027-02-09', 'spend' => 2000]);
        foreach (range(1, 4) as $i) {
            $this->lead(['campaign_id' => $campaign->id]);
        }
        app(AdRules::class)->run();
        $this->assertSame(1000.0, $campaign->fresh()->budget_daily, 'Dear, but only four leads.');

        $this->lead(['campaign_id' => $campaign->id]);
        app(AdRules::class)->run();
        app(AdRules::class)->run();
        $this->travelTo('2027-02-12 06:00:00');
        app(AdRules::class)->run();
        $this->assertSame(750.0, $campaign->fresh()->budget_daily);
        $task = Task::query()->sole();
        $this->assertSame([$marketer->id, $campaign->id, 'The budget of Bhutan in spring went down'], [$task->assigned_to, $task->campaign_id, $task->title]);
        $this->assertStringContainsString('No ad account is connected for TikTok, so change it there yourself.', $task->note);
        $this->assertSame(1, Mail::queued(NoticeMail::class)->count());
    }

    public function test_a_rule_that_can_change_nothing_did_not_run(): void
    {
        $this->onPlan('scale');
        $rule = $this->rule([['is' => 'leads', 'count' => 1, 'days' => 7]], [['do' => 'raise', 'percent' => 50, 'amount' => 1000]], 'campaign');
        $campaign = Campaign::query()->create(['name' => 'Bhutan in spring', 'platform' => 'tiktok', 'channels' => ['tiktok'], 'status' => 'active', 'budget_daily' => 1000]);
        $this->lead(['campaign_id' => $campaign->id]);
        app(AdRules::class)->run();
        $this->assertSame([1000.0, 0], [$campaign->fresh()->budget_daily, $rule->fresh()->runs], 'The budget is as high as the rule allows.');

        $campaign->update(['budget_daily' => 800]);
        $this->travel(1)->days();
        app(AdRules::class)->run();
        $this->assertSame([1000.0, 1], [$campaign->fresh()->budget_daily, $rule->fresh()->runs]);
    }

    public function test_a_campaign_rule_can_pause_an_ad(): void
    {
        $this->rule([['is' => 'no_leads', 'amount' => 1000, 'days' => 3]], [['do' => 'pause']], 'campaign');
        $campaign = Campaign::query()->create(['name' => 'Bhutan in spring', 'platform' => 'facebook', 'channels' => ['facebook'], 'status' => 'active', 'budget_daily' => 1000]);
        CampaignStat::query()->create(['campaign_id' => $campaign->id, 'date' => '2027-02-09', 'spend' => 1000]);
        app(AdRules::class)->run();
        $this->assertSame(['paused', 'It spent ₹1,000 and brought 0 leads and 0 bookings.'], [$campaign->fresh()->status, $campaign->fresh()->paused_reason]);
    }

    public function test_a_rule_that_makes_no_sense_is_refused(): void
    {
        $send = fn (array $if, array $then, string $about = 'lead') => $this->post(route('rules.store'), ['about' => $about, 'if' => $if, 'then' => $then]);
        $label = [['do' => 'label', 'label' => 'X']];
        $send([], $label)->assertSessionHasErrors('if');
        $send([['is' => 'says']], $label)->assertSessionHasErrors('if.0.words');
        $send([['is' => 'says', 'words' => ' , ']], $label)->assertSessionHasErrors('if.0.words');
        $send([['is' => 'bookings', 'count' => 3, 'days' => 7]], $label)->assertSessionHasErrors('if.0.is');
        $send([['is' => 'says', 'words' => 'a'], ['is' => 'says', 'words' => 'b']], $label)->assertSessionHasErrors('if.0.is');
        $send([['is' => 'worth', 'amount' => 0]], $label)->assertSessionHasErrors('if.0.amount');
        $send([['is' => 'worth', 'amount' => 10]], [['do' => 'assign', 'person' => 999999]])->assertSessionHasErrors('then.0.person');
        // The person who does the accounts can't open a lead.
        $send([['is' => 'worth', 'amount' => 10]], [['do' => 'tell', 'person' => $this->member('accounts')->id]])->assertSessionHasErrors('then.0.person');
        $send([['is' => 'leads', 'count' => 1, 'days' => 1]], [['do' => 'pause'], ['do' => 'lower', 'percent' => 10]], 'campaign')->assertSessionHasErrors('then');
        $this->post(route('rules.store'), ['about' => 'lead', 'if' => 'x', 'then' => ['y']])->assertSessionHasErrors(['if', 'then.0.do']);
        $this->assertSame(0, Automation::query()->where('is_own', true)->count());
    }

    public function test_rights_follow_what_the_rule_is_about(): void
    {
        $rule = $this->rule([['is' => 'says', 'words' => 'honeymoon']], [['do' => 'label', 'label' => 'Honeymoon']]);
        $lead = ['about' => 'lead', 'if' => [['is' => 'says', 'words' => 'visa']], 'then' => [['do' => 'stop']]];
        $ads = ['about' => 'campaign', 'if' => [['is' => 'leads', 'count' => 9, 'days' => 7]], 'then' => [['do' => 'pause']]];

        $this->actingAs($this->personWith('leads', 2))->post(route('rules.store'), $lead)->assertForbidden();
        $this->actingAs($this->personWith('marketing', 3))->post(route('rules.store'), $lead)->assertForbidden();
        $this->patch(route('rules.update', $rule), $ads)->assertForbidden();
        $this->delete(route('rules.destroy', $rule))->assertForbidden();
        $this->post(route('rules.store'), $ads)->assertSessionHasNoErrors();
        $this->get(route('marketing.index', ['view' => 'rules']))->assertOk()->assertInertia(fn ($page) => $page->has('own.rules', 2)->where('own.may', ['lead' => false, 'campaign' => true]));

        $this->actingAs($this->personWith('leads', 3))->post(route('rules.flip', $rule), ['enabled' => false])->assertSessionHasNoErrors();
        $this->assertSame([], $this->write('Our honeymoon')->labels);
        $this->patch(route('rules.update', $rule), $lead)->assertSessionHasNoErrors();
        $this->assertSame('A lead mentions "visa"', $rule->fresh()->words('when'));
        $this->delete(route('rules.destroy', $rule))->assertSessionHasNoErrors();

        // The rules that come with TravelSetu are changed in Settings only.
        $this->delete(route('rules.destroy', Automation::query()->where('key', 'first_reply')->sole()))->assertNotFound();
        $this->actingAs($this->owner())->patch(route('settings.automation', Automation::query()->where('is_own', true)->sole()), ['enabled' => false])->assertNotFound();
    }

    public function test_a_small_plan_has_lead_rules_but_no_ad_rules(): void
    {
        $this->onPlan('starter');
        $this->rule([['is' => 'says', 'words' => 'honeymoon']], [['do' => 'label', 'label' => 'Honeymoon']]);
        $this->post(route('rules.store'), ['about' => 'campaign', 'if' => [['is' => 'leads', 'count' => 9, 'days' => 7]], 'then' => [['do' => 'pause']]])->assertForbidden();
        $this->get(route('settings.show', 'automations'))->assertOk()->assertInertia(fn ($page) => $page->has('desk.own.rules', 1)->where('desk.own.may.campaign', false));
    }

    public function test_a_rule_changes_a_budget_only_in_a_plan_that_has_it(): void
    {
        $if = [['is' => 'leads', 'count' => 1, 'days' => 7]];
        $this->onPlan('scale');
        $rule = $this->rule($if, [['do' => 'lower', 'percent' => 25]], 'campaign');
        $campaign = Campaign::query()->create(['name' => 'Bhutan in spring', 'platform' => 'tiktok', 'channels' => ['tiktok'], 'status' => 'active', 'budget_daily' => 1000]);
        $this->lead(['campaign_id' => $campaign->id]);

        $this->onPlan('growth');
        app(AdRules::class)->run();
        $this->assertSame(1000.0, $campaign->fresh()->budget_daily);
        $this->get(route('marketing.index', ['view' => 'rules']))->assertOk()->assertInertia(fn ($page) => $page->where('own.rules.0.in_plan', false)->missing('own.options.then.campaign.lower')->has('own.options.then.campaign.pause'));
        $this->patch(route('rules.update', $rule), ['about' => 'campaign', 'if' => $if, 'then' => [['do' => 'raise', 'percent' => 10, 'amount' => 2000]]])->assertSessionHasErrors(['then.0.do' => 'This step is not part of your plan.']);
        $this->patch(route('rules.update', $rule), ['about' => 'campaign', 'if' => $if, 'then' => [['do' => 'pause']]])->assertRedirect()->assertSessionHasNoErrors();
        app(AdRules::class)->run();
        $this->assertSame('paused', $campaign->fresh()->status);
    }

    public function test_a_label_from_a_rule_can_be_taken_off(): void
    {
        $this->rule([['is' => 'place', 'place' => 'Bhutan']], [['do' => 'label', 'label' => 'Mountains']]);
        $lead = $this->lead(['labels' => ['retarget']]);
        $this->assertEqualsCanonicalizing(['retarget', 'Mountains'], $lead->fresh()->labels);
        $this->post(route('leads.labels', $lead), ['labels' => ['retarget', 'Mountains', 'urgent']])->assertSessionHasNoErrors();
        $this->post(route('leads.labels', $lead), ['labels' => ['retarget', 'urgent']])->assertSessionHasNoErrors();
        $this->post(route('leads.labels', $lead), ['labels' => ['Made up']])->assertSessionHasErrors('labels.0');
        $this->assertSame(['retarget', 'urgent'], $lead->fresh()->labels);
    }
}
