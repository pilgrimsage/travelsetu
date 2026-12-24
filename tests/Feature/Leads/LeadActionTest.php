<?php

namespace Tests\Feature\Leads;

use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\Task;
use App\Models\Trip;
use App\Services\Leads\Funnel;
use Tests\TestCase;

/** The buttons on a lead. */
class LeadActionTest extends TestCase
{
    private Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->practise('whatsapp', 'razorpay');
        $this->lead = $this->lead();
        $this->actingAs($this->owner());
    }

    public function test_a_lost_lead_needs_a_reason_and_can_come_back(): void
    {
        $this->post(route('leads.lost', $this->lead), [])->assertSessionHasErrors('reason');
        $this->post(route('leads.lost', $this->lead), ['reason' => 'Went with a friend'])->assertSessionHasNoErrors();
        $this->assertSame(['lost', 'Went with a friend'], [$this->lead->fresh()->status->value, $this->lead->fresh()->lost_reason]);
        $this->assertSame(0, FollowUp::query()->where('status', 'pending')->count(), 'Nobody writes to a lost lead.');
        $this->post(route('leads.reopen', $this->lead))->assertSessionHasNoErrors();
        $this->assertSame('ready_for_itinerary', $this->lead->fresh()->status->value);
    }

    public function test_a_lead_moves_with_its_open_work(): void
    {
        $member = $this->member();
        $task = $this->lead->tasks()->create(['title' => 'Send the hotel list', 'assigned_to' => $this->owner()->id]);
        $this->post(route('leads.transfer', $this->lead), ['user_id' => $member->id])->assertSessionHasErrors('reason');
        $this->post(route('leads.transfer', $this->lead), ['user_id' => $member->id, 'reason' => 'Speaks Marathi'])->assertSessionHasNoErrors();
        $this->assertSame([$member->id, $member->id], [$this->lead->fresh()->assigned_to, $task->fresh()->assigned_to]);

        $this->agency();
        $stranger = $this->member();
        $this->enter($this->lead->agency);
        $this->post(route('leads.transfer', $this->lead), ['user_id' => $stranger->id, 'reason' => 'x'])->assertSessionHasErrors('user_id');
    }

    public function test_a_follow_up_is_planned_done_and_skipped(): void
    {
        $this->post(route('leads.follow-up', $this->lead), ['action' => 'plan', 'at' => '2027-02-10T09:00'])->assertSessionHasErrors('form');
        $this->post(route('leads.follow-up', $this->lead), ['action' => 'plan', 'at' => '2027-02-12T16:30'])->assertSessionHasNoErrors();
        $this->assertSame('2027-02-12 11:00:00', $this->lead->fresh()->next_follow_up_at->toDateTimeString());
        $this->post(route('leads.follow-up', $this->lead), ['action' => 'done', 'note' => 'Spoke for ten minutes'])->assertSessionHasNoErrors();
        $this->assertTrue(LeadEvent::query()->where('kind', 'step')->where('body', 'Spoke for ten minutes')->exists());
    }

    public function test_a_booking_checks_its_money_and_dates(): void
    {
        $form = ['title' => 'Bhutan for two', 'starts_on' => '2027-04-20', 'nights' => 5, 'adults' => 2, 'total' => 80000, 'advance' => 24000, 'balance_due_on' => '2027-03-20'];
        foreach (['starts_on' => '2027-02-09', 'advance' => 90000, 'total' => 0, 'balance_due_on' => '2027-05-01'] as $field => $wrong) {
            $this->post(route('leads.confirm', $this->lead), [$field => $wrong] + $form)->assertSessionHasErrors();
        }
        $this->assertSame(0, Trip::query()->count());
        $this->post(route('leads.confirm', $this->lead), $form)->assertSessionHasNoErrors();
        $trip = Trip::query()->sole();
        $this->assertSame([80000.0, '2027-04-25'], [$trip->total, $trip->ends_on->toDateString()]);
        $this->post(route('leads.confirm', $this->lead), $form)->assertSessionHasErrors('form');
        $this->assertSame(1, Trip::query()->count());
    }

    public function test_the_record_can_be_locked_as_proof(): void
    {
        $this->post(route('leads.events.store', $this->lead), ['kind' => 'agreed', 'title' => 'Two rooms on the same floor'])->assertSessionHasNoErrors();
        $event = LeadEvent::query()->where('title', 'Two rooms on the same floor')->sole();
        $this->assertTrue($event->is_agreed);
        $this->post(route('leads.events.lock', $this->lead))->assertSessionHasNoErrors();
        $this->post(route('leads.events.agree', [$this->lead, $event]))->assertSessionHasErrors('form');
        $this->get(route('leads.proof', $this->lead))->assertOk()->assertHeader('content-type', 'application/pdf');

        $other = $this->lead(['phone' => '+91 55500 70001']);
        $this->post(route('leads.events.agree', [$other, $event]))->assertNotFound();
    }

    public function test_notes_labels_and_pausing(): void
    {
        $this->post(route('leads.notes.store', $this->lead), ['body' => 'Vegetarian', 'pinned' => true])->assertSessionHasNoErrors();
        $note = $this->lead->noteList()->sole();
        $this->delete(route('leads.notes.destroy', [$this->lead(['phone' => '+91 55500 70002']), $note]))->assertNotFound();
        $this->delete(route('leads.notes.destroy', [$this->lead, $note]))->assertSessionHasNoErrors();

        $this->post(route('leads.labels', $this->lead), ['labels' => ['made-up']])->assertSessionHasErrors('labels.0');
        $this->post(route('leads.automation', $this->lead), ['paused' => true, 'reason' => 'Asked for quiet'])->assertSessionHasNoErrors();
        $this->assertTrue($this->lead->fresh()->automationPaused());
    }

    public function test_the_plan_of_a_lead_makes_tasks_for_the_team(): void
    {
        $member = $this->member();
        $lanes = ['during' => [['id' => 'call', 'title' => 'Call about rooms', 'done' => false, 'date' => '2027-02-12', 'time' => '15:00', 'user_id' => $member->id]]];
        $lane = array_key_first(Funnel::LANES);
        $this->put(route('leads.plan', $this->lead), ['lanes' => [$lane => $lanes['during']]])->assertSessionHasNoErrors();
        $task = Task::query()->where('title', 'like', '%Call about rooms%')->sole();
        $this->assertSame([$member->id, '2027-02-12 09:30:00'], [$task->assigned_to, $task->due_at->toDateTimeString()]);
        $this->delete(route('leads.plan.reset', $this->lead))->assertSessionHasNoErrors();
        $this->assertSame(0, Task::query()->count());
    }

    public function test_many_leads_at_once(): void
    {
        $member = $this->personWith('leads', 2);
        $second = $this->lead(['phone' => '+91 55500 70003']);
        $ids = [$this->lead->id, $second->id];
        $this->actingAs($member)->post(route('leads.bulk'), ['ids' => $ids, 'action' => 'delete'])->assertForbidden();
        $this->post(route('leads.bulk'), ['ids' => $ids, 'action' => 'assign', 'user_id' => $member->id])->assertSessionHasNoErrors();
        $this->assertSame(2, Lead::query()->where('assigned_to', $member->id)->count());
        $this->post(route('leads.bulk'), ['ids' => $ids, 'action' => 'lost', 'reason' => 'Old list'])->assertSessionHasNoErrors();
        $this->assertSame(2, Lead::query()->where('status', 'lost')->count());
        $this->actingAs($this->personWith('leads', 3))->post(route('leads.bulk'), ['ids' => $ids, 'action' => 'delete'])->assertSessionHasNoErrors();
        $this->assertSame(0, Lead::query()->count());
    }

    public function test_a_card_on_the_board_moves_back_and_forth(): void
    {
        $this->post(route('pipeline.move', $this->lead), ['stage' => 'quoted'])->assertSessionHasErrors('amount');
        $this->post(route('pipeline.move', $this->lead), ['stage' => 'quoted', 'amount' => 90000])->assertSessionHasNoErrors();
        $this->assertSame([90000.0, 'itinerary_sent'], [$this->lead->fresh()->quoted_amount, $this->lead->fresh()->status->value]);
        $this->post(route('pipeline.move', $this->lead), ['stage' => 'engaged'])->assertSessionHasNoErrors();

        $booked = $this->bookedTrip(lead: $this->lead->fresh());
        $this->post(route('pipeline.move', $booked->lead), ['stage' => 'engaged'])->assertSessionHasErrors('form');
    }
}
