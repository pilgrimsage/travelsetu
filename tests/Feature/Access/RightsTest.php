<?php

namespace Tests\Feature\Access;

use App\Enums\Page;
use App\Models\Role;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Who may open which page, and who may do what on it. */
class RightsTest extends TestCase
{
    private const PAGES = [
        'marketing' => 'marketing.index', 'leads' => 'leads.index', 'inbox' => 'inbox', 'pipeline' => 'pipeline', 'calendar' => 'calendar', 'itineraries' => 'itineraries.index',
        'bookings' => 'bookings.index', 'documents' => 'documents.index', 'payments' => 'payments.index', 'customers' => 'customers.index', 'aftersales' => 'aftersales.index',
        'feedback' => 'feedback', 'funnel' => 'funnel', 'calls' => 'calls.index', 'spend' => 'spend', 'reports' => 'reports', 'teamspace' => 'team-space', 'dashboard' => 'dashboard', 'settings' => 'settings.show',
    ];

    public function test_the_list_above_covers_every_page(): void
    {
        $this->assertEqualsCanonicalizing(array_column(Page::cases(), 'value'), array_keys(self::PAGES));
    }

    public function test_the_owner_opens_every_page_of_an_empty_agency(): void
    {
        $this->agency('scale');
        $this->actingAs($this->owner());

        foreach (self::PAGES as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_a_page_opens_only_with_the_right_to_see_it(): void
    {
        $this->agency('scale');

        foreach (self::PAGES as $page => $route) {
            $this->actingAs($this->personWith($page, 1))->get(route($route))->assertOk();
        }
        $nobody = $this->member(rights: []);
        foreach (self::PAGES as $route) {
            $this->actingAs($nobody)->get(route($route))->assertForbidden();
        }
    }

    public function test_a_viewer_can_look_but_not_change(): void
    {
        $this->agency('scale');
        $lead = $this->lead();
        $trip = $this->bookedTrip();
        $this->actingAs($this->member(rights: array_fill_keys(array_keys(self::PAGES), 1)));

        $this->patch(route('leads.update', $lead), ['name' => 'Changed'])->assertForbidden();
        $this->post(route('leads.confirm', $lead))->assertForbidden();
        $this->post(route('pipeline.move', $lead))->assertForbidden();
        $this->post(route('bookings.items.store', $trip))->assertForbidden();
        $this->post(route('payments.invoices.store', $trip))->assertForbidden();
        $this->post(route('documents.ask', $trip))->assertForbidden();
        $this->post(route('customers.store'))->assertForbidden();
        $this->patch(route('settings.update'))->assertForbidden();
        $this->post(route('settings.team.invite'))->assertForbidden();
        $this->assertSame('Priya Nair', $lead->fresh()->name);
    }

    public function test_only_checkers_approve_money_papers_and_deletions(): void
    {
        $this->agency('scale');
        $lead = $this->lead();
        $trip = $this->bookedTrip();
        $this->actingAs($this->member(rights: array_fill_keys(array_keys(self::PAGES), 2)));

        $this->post(route('payments.invoices.record', $trip->invoices()->first()), ['amount' => 100, 'method' => 'cash'])->assertForbidden();
        $this->post(route('payments.ledger.store', $trip))->assertForbidden();
        $this->post(route('documents.approve', $trip))->assertForbidden();
        $this->post(route('bookings.cancel', $trip))->assertForbidden();
        $this->delete(route('leads.destroy', $lead))->assertForbidden();
        $this->delete(route('customers.destroy', $lead->customer))->assertForbidden();
        $this->patch(route('settings.update'))->assertForbidden();
        $this->assertSame(0, $trip->payments()->count());
    }

    /** @return array<string, array{string, string, int}> */
    public static function defaultRights(): array
    {
        return [
            'a sales agent works on leads' => ['sales_agent', 'leads', 2], 'a sales agent does not see reports' => ['sales_agent', 'reports', 0], 'a sales agent does not see settings' => ['sales_agent', 'settings', 0],
            'accounts checks payments' => ['accounts', 'payments', 3], 'accounts does not see leads' => ['accounts', 'leads', 0], 'marketing checks campaigns' => ['marketing', 'marketing', 3], 'the owner checks everything' => ['owner', 'settings', 3],
        ];
    }

    #[DataProvider('defaultRights')]
    public function test_the_roles_every_agency_starts_with(string $role, string $page, int $level): void
    {
        $this->agency();

        $this->assertSame($level, $this->member($role)->accessLevel($page)->value);
    }

    public function test_own_rights_win_over_the_role(): void
    {
        $this->agency();
        $agent = $this->member('sales_agent', ['reports' => 1]);

        $this->assertTrue($agent->canOpen('reports'));
        $this->assertFalse($agent->canOpen('leads'));
        $this->actingAs($agent)->get(route('leads.index'))->assertForbidden();
    }

    public function test_changing_a_role_changes_everyone_who_has_it(): void
    {
        $this->agency();
        $agent = $this->member('sales_agent');
        $role = Role::query()->where('key', 'sales_agent')->firstOrFail();
        $this->actingAs($this->owner())->patch(route('settings.roles.update', $role), ['name' => $role->name, 'rights' => ['reports' => 1] + $role->rights])->assertSessionHasNoErrors();

        $this->assertTrue(User::query()->with('role')->find($agent->id)->canOpen('reports'));
    }

    public function test_whole_lists_leave_only_with_a_checker(): void
    {
        $this->agency();
        $lead = $this->lead();
        $lists = ['leads' => route('leads.export'), 'customers' => route('customers.export'), 'payments' => route('payments.export'), 'reports' => route('reports.export', 'leads')];
        foreach ($lists as $page => $url) {
            $this->actingAs($this->personWith($page, 2))->get($url)->assertForbidden();
            $this->actingAs($this->personWith($page, 3))->get($url)->assertDownload()
                ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        }
        // One lead that is open on the screen is fine.
        $this->actingAs($this->personWith('leads', 1))->get(route('leads.export', ['ids' => $lead->id]))->assertOk();
        $this->get(route('leads.export', ['ids' => "{$lead->id},{$lead->id}2"]))->assertForbidden();
    }

    public function test_guests_are_sent_to_the_sign_in_page(): void
    {
        $this->get(route('leads.index'))->assertRedirect(route('login'));
    }

    public function test_someone_who_left_is_signed_out(): void
    {
        $this->agency();
        $agent = $this->member();
        $agent->update(['is_active' => false]);

        $this->actingAs($agent)->get(route('leads.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_agency_people_never_reach_the_platform_admin(): void
    {
        $this->agency();

        $this->actingAs($this->owner())->get(route('platform.home'))->assertForbidden();
        $this->actingAs($this->platformAdmin())->get(route('platform.home'))->assertOk();
    }
}
