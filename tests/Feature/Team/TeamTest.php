<?php

namespace Tests\Feature\Team;

use App\Enums\Page;
use App\Exceptions\UserFacing;
use App\Models\Invitation;
use App\Models\Role;
use App\Models\Task;
use App\Models\TeamChannel;
use App\Models\TeamMessage;
use App\Models\User;
use App\Services\Team\TeamDesk;
use App\Services\Team\TeamRoom;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Who works here, what they may do, and what they say to each other. */
class TeamTest extends TestCase
{
    private TeamDesk $desk;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->agency();
        $this->desk = app(TeamDesk::class);
    }

    private function role(string $key): int
    {
        return Role::query()->where('key', $key)->value('id');
    }

    private function rights(array $some = []): array
    {
        return $some + array_fill_keys(array_column(Page::cases(), 'value'), 0);
    }

    public function test_nobody_gives_away_rights_they_do_not_have(): void
    {
        $manager = $this->member('manager');
        $manager->update(['rights' => $this->rights(['settings' => 3, 'leads' => 2])]);
        $manager = User::query()->with('role')->findOrFail($manager->id);

        foreach ([
            fn () => $this->desk->invite(['name' => 'A', 'email' => 'a@example.com', 'role_id' => $this->role('owner')], $manager),
            fn () => $this->desk->invite(['name' => 'A', 'email' => 'a@example.com', 'role_id' => $this->role('accounts')], $manager),
            fn () => $this->desk->saveRole(null, ['name' => 'Boss', 'rights' => $this->rights(['payments' => 3])], $manager),
            fn () => $this->desk->update($manager, ['rights' => $this->rights(['payments' => 3])], $manager),
            fn () => $this->desk->update($this->owner(), ['role_id' => $this->role('sales_agent')], $manager),
            fn () => $this->desk->remove($this->owner(), null, $manager),
        ] as $i => $attempt) {
            try {
                $attempt();
                $this->fail("Attempt {$i} went through.");
            } catch (UserFacing) {
                $this->addToAssertionCount(1);
            }
        }
        $this->desk->invite(['name' => 'B', 'email' => 'b@example.com', 'role_id' => $this->role('sales_agent'), 'rights' => $this->rights(['leads' => 2])], $manager);
        $this->assertSame(1, Invitation::query()->count());
    }

    public function test_an_agency_always_keeps_an_owner(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->patch(route('settings.team.update', $owner), ['role_id' => $this->role('manager')])->assertSessionHasErrors('form');

        $second = $this->member('owner');
        $this->actingAs($second)->delete(route('settings.team.remove', $owner))->assertSessionHasNoErrors();
        $this->assertSame($second->id, agency()->owner_id);
    }

    public function test_the_plan_limits_the_team_and_open_invitations_hold_a_seat(): void
    {
        $this->onPlan('starter');
        $this->desk->invite(['name' => 'A', 'email' => 'a@example.com', 'role_id' => $this->role('sales_agent')], $this->owner());
        $this->assertSame(0, $this->desk->seatsLeft());
        $this->actingAs($this->owner())->post(route('settings.team.invite'), ['name' => 'B', 'email' => 'b@example.com', 'role_id' => $this->role('sales_agent')])->assertSessionHasErrors('form');

        agency()->forceFill(['status' => 'trial'])->save();
        $this->enter(agency());
        $this->assertSame(8, $this->desk->seatsLeft(), 'A trial has room for ten.');
    }

    public function test_leaving_the_team_moves_the_leads_and_ends_the_session(): void
    {
        $leaver = $this->member();
        $heir = $this->member();
        $lead = $this->lead(['assigned_to' => $leaver->id]);
        $this->actingAs($leaver)->get(route('leads.index'))->assertOk();

        $this->actingAs($this->owner())->delete(route('settings.team.remove', $leaver), ['heir' => $heir->id])->assertSessionHasNoErrors();
        $this->assertSame($heir->id, $lead->fresh()->assigned_to);
        $this->actingAs($leaver->fresh())->get(route('leads.index'))->assertRedirect(route('login'));
    }

    public function test_what_someone_did_all_day_is_for_the_owner(): void
    {
        $member = $this->member();
        $this->actingAs($this->member(rights: ['settings' => 3]))->get(route('settings.team.show', $member))->assertInertia(fn ($page) => $page->where('activity', null));
        $this->actingAs($this->owner())->get(route('settings.team.show', $member))->assertInertia(fn ($page) => $page->whereNot('activity', null));
    }

    public function test_private_messages_stay_between_two_people(): void
    {
        [$a, $b, $c] = [$this->member(), $this->member(), $this->member()];
        $this->travel(1)->minutes();
        $room = app(TeamRoom::class);
        $channel = $room->directWith($a, $b);
        $this->assertTrue($channel->is($room->directWith($b, $a)));
        $room->post($channel, ['body' => 'Between us'], $a);

        $this->assertSame([1, 0], [$room->unreadTotal($b), $room->unreadTotal($c)]);
        $this->actingAs($c)->post(route('team-space.post', $channel), ['body' => 'Hello?'])->assertNotFound();
        $this->get(route('team-space', ['c' => $channel->id]))->assertOk()->assertDontSee('Between us');
        $this->actingAs($b)->get(route('team-space', ['c' => $channel->id]))->assertSee('Between us');
        $this->assertSame(0, $room->unreadTotal($b));
    }

    public function test_a_message_becomes_a_task_and_an_approval_needs_someone_else(): void
    {
        [$a, $b] = [$this->member(), $this->member()];
        $channel = TeamChannel::query()->where('kind', 'team')->first();
        $lead = $this->lead();
        $this->actingAs($a)->post(route('team-space.post', $channel), ['body' => 'Please give 10% off', 'tag' => 'approval', 'lead_id' => $lead->id, 'task_for' => $b->id, 'due_at' => '2027-02-10T18:00'])->assertSessionHasNoErrors();

        $task = Task::query()->sole();
        $this->assertSame([$b->id, $lead->id, '2027-02-10 12:30:00'], [$task->assigned_to, $task->lead_id, $task->due_at->utc()->toDateTimeString()]);
        $message = TeamMessage::query()->sole();
        $this->post(route('team-space.answer', $message), ['approve' => true])->assertSessionHasErrors('form');
        $this->actingAs($b)->post(route('team-space.answer', $message), ['approve' => true])->assertSessionHasNoErrors();
        $this->assertSame(['approved', $b->id], [$message->fresh()->approval, $message->fresh()->approved_by]);
    }
}
