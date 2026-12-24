<?php

namespace Tests\Feature\Calendar;

use App\Models\Appointment;
use App\Models\CalendarEvent;
use App\Models\Message;
use App\Models\Task;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->practise('whatsapp');
        $this->actingAs($this->owner());
    }

    public function test_an_event_is_added_changed_and_removed(): void
    {
        $event = ['type' => 'employees', 'title' => 'Team lunch', 'day' => '2027-02-12', 'time' => '13:00', 'also_task' => true];
        $this->post(route('calendar.store'), ['until' => '2027-02-11'] + $event)->assertSessionHasErrors('until');
        $this->post(route('calendar.store'), $event)->assertSessionHasNoErrors();
        $saved = CalendarEvent::query()->sole();
        $this->assertSame(['2027-02-12 07:30:00', false], [$saved->starts_at->toDateTimeString(), $saved->all_day]);
        $this->assertSame('Team lunch', Task::query()->sole()->title);

        $this->patch(route('calendar.update', $saved), ['time' => null, 'until' => '2027-02-13'] + $event)->assertSessionHasNoErrors();
        $this->assertTrue($saved->fresh()->all_day);
        $this->get(route('calendar', ['view' => 'month', 'date' => '2027-02-01']))->assertOk()->assertSee('Team lunch');
        $this->delete(route('calendar.destroy', $saved))->assertSessionHasNoErrors();
        $this->assertSame(0, CalendarEvent::query()->count());
    }

    public function test_the_calendar_opens_today_and_survives_a_strange_date(): void
    {
        $this->get(route('calendar'))->assertOk()->assertInertia(fn ($page) => $page->where('on', '2027-02-10'));
        $this->get(route('calendar', ['date' => '2027-13-45', 'view' => 'nothing']))->assertOk();
        $this->get(route('calendar', ['date' => ['x']]))->assertOk();
    }

    public function test_personal_to_dos_are_private(): void
    {
        $mine = $this->member();
        $this->actingAs($mine)->post(route('tasks.store'), ['title' => 'Dentist', 'kind' => 'personal', 'due_at' => '2027-02-11T09:00'])->assertSessionHasNoErrors();
        $task = Task::query()->sole();
        $this->assertSame([$mine->id, '2027-02-11 03:30:00'], [$task->assigned_to, $task->due_at->toDateTimeString()]);
        $this->actingAs($this->owner())->patch(route('tasks.update', $task), ['done' => true])->assertNotFound();
        $this->get(route('team-space'))->assertDontSee('Dentist');
        $this->actingAs($mine)->patch(route('tasks.update', $task), ['done' => true])->assertSessionHasNoErrors();
        $this->assertSame($mine->id, $task->fresh()->done_by);
        $this->patch(route('tasks.update', $task), ['done' => false]);
        $this->assertNull($task->fresh()->done_at);
    }

    public function test_the_team_books_moves_and_reminds(): void
    {
        $lead = $this->lead();
        $this->post(route('appointments.store'), ['title' => 'Call with Priya', 'kind' => 'video_call', 'starts_at' => '2027-02-12T11:00:00+05:30', 'lead_id' => $lead->id, 'meeting_link' => 'http://meet.example', 'tell' => true])->assertSessionHasErrors('meeting_link');
        $this->post(route('appointments.store'), ['title' => 'Call with Priya', 'kind' => 'video_call', 'starts_at' => '2027-02-12T11:00:00+05:30', 'lead_id' => $lead->id, 'meeting_link' => 'https://meet.example/x', 'tell' => true])->assertSessionHasNoErrors();
        $appointment = Appointment::query()->sole();
        $this->assertSame('2027-02-12 05:30:00', $appointment->starts_at->toDateTimeString());
        $sent = Message::query()->where('direction', 'out')->count();
        $this->post(route('appointments.remind', $appointment))->assertSessionHasNoErrors();
        $this->assertSame($sent + 1, Message::query()->where('direction', 'out')->count());

        $this->patch(route('appointments.update', $appointment), ['starts_at' => '2027-02-13T11:00:00+05:30'])->assertSessionHasNoErrors();
        $this->patch(route('appointments.update', $appointment), ['status' => 'cancelled'])->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', '2027-02-13 05:30:00'], [$appointment->fresh()->status, $appointment->fresh()->starts_at->toDateTimeString()]);
        $this->getJson(route('appointments.slots', ['date' => '2027-02-13']))->assertOk()->assertJsonStructure(['day', 'next']);
    }

    public function test_a_viewer_can_look_and_nothing_else(): void
    {
        $this->actingAs($this->personWith('calendar', 1))->get(route('calendar'))->assertOk();
        $this->post(route('calendar.store'), ['type' => 'employees', 'title' => 'x', 'day' => '2027-02-12'])->assertForbidden();
        $this->post(route('appointments.store'), ['title' => 'x'])->assertForbidden();
    }
}
