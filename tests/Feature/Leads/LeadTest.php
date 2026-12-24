<?php

namespace Tests\Feature\Leads;

use App\Enums\Channel;
use App\Models\Customer;
use App\Models\Lead;
use App\Services\Leads\LeadIntake;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class LeadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->actingAs($this->owner());
    }

    private function form(array $data = []): array
    {
        return $data + ['name' => 'Ritu Agarwal', 'phone' => '+91 55500 41001', 'channel' => 'whatsapp', 'destination' => 'Kerala', 'adults' => 2];
    }

    public function test_a_lead_from_the_form_gets_a_number_a_customer_and_a_history(): void
    {
        $this->post(route('leads.store'), $this->form())->assertSessionHasNoErrors();

        $lead = Lead::query()->with(['customer', 'events'])->sole();
        $this->assertMatchesRegularExpression('/^[A-Z0-9]+-2027-0001$/', $lead->ref);
        $this->assertSame('Ritu Agarwal', $lead->customer->name);
        $this->assertSame('Enquiry on WhatsApp', $lead->events->first()->title);
        $this->assertSame('new', $lead->stage->value);
    }

    public function test_a_phone_or_an_email_is_needed(): void
    {
        $this->post(route('leads.store'), $this->form(['phone' => null]))->assertSessionHasErrors('phone');
        $this->post(route('leads.store'), $this->form(['phone' => null, 'email' => 'ritu@example.com', 'channel' => 'email']))->assertSessionHasNoErrors();
    }

    public function test_the_same_person_stays_one_customer(): void
    {
        $first = $this->lead(['phone' => '+91 55500 41001']);
        $second = $this->lead(['phone' => '055500 41001', 'destination' => 'Goa']);

        $this->assertSame($first->customer_id, $second->customer_id);
        $this->assertSame(1, Customer::query()->count());
        $this->assertTrue(app(LeadIntake::class)->duplicatesOf('5550041001', null)->is($second));
    }

    public function test_a_new_detail_moves_score_and_warmth(): void
    {
        $lead = $this->lead(['travel_date' => null, 'nights' => null, 'budget_per_person' => null]);
        $before = $lead->score;
        $lead->update(['travel_date' => '2027-03-10', 'nights' => 5, 'budget_per_person' => 90000]);

        $this->assertGreaterThan($before, $lead->score);
        $this->assertContains($lead->temperature, ['warm', 'hot']);
    }

    public function test_a_lost_lead_keeps_its_reason_and_can_come_back(): void
    {
        $lead = $this->lead();
        $this->post(route('leads.lost', $lead), ['reason' => 'Went with someone else'])->assertSessionHasNoErrors();
        $this->assertSame(['lost', 'Went with someone else', 'lost'], [$lead->refresh()->status->value, $lead->lost_reason, $lead->stage->value]);

        $this->post(route('leads.reopen', $lead));
        $this->assertTrue($lead->refresh()->status->isOpen());
        $this->assertNull($lead->lost_reason);
    }

    public function test_handing_a_lead_over_needs_a_reason_and_is_written_down(): void
    {
        $lead = $this->lead();
        $agent = $this->member();
        $this->post(route('leads.transfer', $lead), ['user_id' => $agent->id])->assertSessionHasErrors('reason');
        $this->post(route('leads.transfer', $lead), ['user_id' => $agent->id, 'reason' => 'Speaks Bengali']);

        $this->assertSame($agent->id, $lead->refresh()->assigned_to);
        $this->assertSame('Speaks Bengali', $lead->transfers()->sole()->reason);
    }

    public function test_new_leads_go_round_the_people_who_take_them(): void
    {
        $this->owner()->update(['takes_leads' => false]);
        $one = $this->member();
        $two = $this->member();

        $got = collect(range(1, 4))->map(function () {
            $this->travel(1)->minutes();

            return $this->lead()->assigned_to;
        });

        $this->assertEqualsCanonicalizing([$one->id, $one->id, $two->id, $two->id], $got->all());
        $this->assertNotSame($got[0], $got[1]);
    }

    public function test_the_list_finds_filters_and_exports(): void
    {
        $this->lead(['name' => 'Zoya Khan', 'channel' => Channel::Instagram, 'handle' => 'zoya']);
        $this->lead(['name' => '=cmd()', 'destination' => 'Goa']);

        $this->get(route('leads.index', ['q' => 'zoya']))->assertInertia(fn ($page) => $page->has('leads.data', 1)->where('leads.data.0.name', 'Zoya Khan'));
        $sheet = $this->get(route('leads.export', ['format' => 'csv']))->assertOk();
        $this->assertStringContainsString("'=cmd()", $sheet->getContent());
    }

    public function test_a_locked_history_cannot_be_changed_even_in_the_database(): void
    {
        $lead = $this->lead();
        $this->post(route('leads.events.store', $lead), ['kind' => 'agreed', 'title' => 'Agreed on two rooms', 'body' => 'By phone'])->assertSessionHasNoErrors();
        $event = $lead->events()->latest('id')->first();
        $this->post(route('leads.events.lock', $lead));
        $this->assertNotNull($event->fresh()->locked_at);
        $this->post(route('leads.events.agree', [$lead, $event]))->assertSessionHasErrors('form');

        $this->expectException(QueryException::class);
        $event->fresh()->update(['title' => 'Something else']);
    }
}
