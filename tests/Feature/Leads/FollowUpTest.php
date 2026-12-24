<?php

namespace Tests\Feature\Leads;

use App\Enums\Channel;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Services\Automation\ScheduledWork;
use App\Services\Messaging\Inbound;
use App\Services\Messaging\Outbox;
use Tests\TestCase;

/** Reminders for travellers who go quiet. */
class FollowUpTest extends TestCase
{
    private Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->practise('whatsapp');
        $this->lead = $this->lead(['phone' => '+91 55500 41001']);
        $outbox = app(Outbox::class);
        $outbox->send($outbox->open($this->lead, Channel::WhatsApp), 'Here is your plan.', 'user', $this->owner());
    }

    private function run5(): void
    {
        app(ScheduledWork::class)->followUps();
    }

    public function test_a_message_starts_the_ladder_and_the_last_step_is_a_person(): void
    {
        $steps = FollowUp::query()->orderBy('due_at')->get();

        $this->assertSame(['auto', 'auto', 'auto', 'auto', 'manual'], $steps->pluck('mode')->all());
        // Sent at 11:30, so seven hours later is 18:30 on the same day.
        $this->assertSame('2027-02-10 18:30', $steps[0]->due_at->timezone('Asia/Kolkata')->format('Y-m-d H:i'));
        $this->assertTrue($steps[0]->due_at->equalTo($this->lead->fresh()->next_follow_up_at));
    }

    public function test_a_reminder_goes_out_once_when_it_is_due(): void
    {
        $this->run5();
        $this->assertSame(0, $this->lead->conversations()->first()->messages()->where('author', 'system')->count());

        $this->travel(8)->hours();
        $this->run5();
        $this->run5();
        $this->assertSame(1, $this->lead->conversations()->first()->messages()->where('author', 'system')->count());
    }

    public function test_nothing_is_sent_at_night(): void
    {
        $this->travel(11)->hours(); // 22:30 in Kolkata
        $this->run5();

        $this->assertSame(0, $this->lead->conversations()->first()->messages()->where('author', 'system')->count());
        $this->assertSame('2027-02-11 09', FollowUp::query()->where('rung', 'first')->sole()->due_at->timezone('Asia/Kolkata')->format('Y-m-d H'));
    }

    public function test_an_answer_stops_the_reminders(): void
    {
        app(Inbound::class)->receive(Channel::WhatsApp, '915550041001', 'Priya', 'Let me ask my family.');
        $this->assertSame(0, FollowUp::query()->where('status', 'pending')->where('created_at', '<', now()->subSecond())->count());

        $this->travel(8)->hours();
        $this->run5();
        $this->assertSame(0, $this->lead->conversations()->first()->messages()->where('author', 'system')->count());
    }

    public function test_reminders_can_be_switched_off_for_one_lead(): void
    {
        $this->actingAs($this->owner())->post(route('leads.automation', $this->lead), ['paused' => true])->assertSessionHasNoErrors();
        $this->travel(8)->hours();
        $this->run5();

        $this->assertSame(0, $this->lead->conversations()->first()->messages()->where('author', 'system')->count());
    }

    public function test_a_booking_ends_the_ladder(): void
    {
        $this->bookedTrip(lead: $this->lead->fresh());

        $this->assertSame(0, FollowUp::query()->where('status', 'pending')->count());
    }
}
