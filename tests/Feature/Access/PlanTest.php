<?php

namespace Tests\Feature\Access;

use App\Exceptions\UserFacing;
use App\Models\Automation;
use App\Models\ItineraryTemplate;
use App\Models\Role;
use App\Services\AfterSales\AfterSales;
use App\Services\Payments\Cashier;
use App\Services\Payments\Papers;
use App\Services\Payments\Terms;
use App\Services\Team\TeamDesk;
use App\Services\Trips\TravellerPortal;
use Tests\TestCase;

/** What each plan opens, and what happens when a plan ends. */
class PlanTest extends TestCase
{
    public function test_everything_is_open_during_the_trial(): void
    {
        $this->agency('starter', 'trial');

        foreach (array_keys(config('travelsetu.features')) as $feature) {
            $this->assertTrue(agency()->allows($feature), $feature);
        }
    }

    public function test_starter_shows_the_papers_but_does_not_collect_them(): void
    {
        $this->agency('starter');
        $trip = $this->bookedTrip();
        $this->actingAs($this->owner());

        $this->get(route('documents.show', $trip))->assertOk();
        $this->post(route('documents.ask', $trip))->assertSessionHas('error');
        $this->assertSame([], app(TravellerPortal::class)->present($trip)['travellers']);
        $this->assertFalse(Automation::query()->where('key', 'document_request')->first()->runs());

        $this->onPlan('growth');
        $this->assertCount(1, app(TravellerPortal::class)->present($trip->fresh())['travellers']);
        $this->assertTrue(Automation::query()->where('key', 'document_request')->first()->runs());
    }

    public function test_a_rule_outside_the_plan_cannot_be_switched_on(): void
    {
        $this->agency('starter');
        $rule = Automation::query()->where('key', 'raise_winner')->first();
        $rule->update(['enabled' => false]);

        $this->actingAs($this->owner())->patch(route('settings.automation', $rule), ['enabled' => true])->assertSessionHasErrors('form');
        $this->assertFalse($rule->fresh()->enabled);
    }

    public function test_paying_the_last_invoice_works_without_gst_in_the_plan(): void
    {
        $this->agency('starter');
        agency()->putSettings(['tax' => ['enabled' => true]]);
        $trip = $this->bookedTrip();
        foreach ($trip->invoices as $invoice) {
            app(Cashier::class)->record($invoice, $invoice->amount, 'cash');
        }

        $this->assertSame(['voucher'], $trip->papers()->pluck('kind')->all());
        $this->assertSame('GST invoices are not part of your plan.', app(Papers::class)->whyNot($trip->fresh('invoices'), 'tax_invoice'));
    }

    public function test_suppliers_after_sales_and_reports_follow_the_plan(): void
    {
        $this->agency('starter');
        $trip = $this->bookedTrip();
        $this->actingAs($this->owner());

        $this->post(route('bookings.items.ask', [$trip, $trip->items()->first() ?? 0]))->assertSessionHas('error');
        $this->get(route('aftersales.create'))->assertRedirect(route('billing.show'));
        $this->post(route('reports.saved.store'), ['name' => 'Mine'])->assertForbidden();
        $this->assertSame(0, app(AfterSales::class)->runDue());
    }

    public function test_the_team_cannot_grow_past_the_plan(): void
    {
        $this->agency('starter');
        $desk = app(TeamDesk::class);
        $role = Role::query()->where('key', 'sales_agent')->value('id');
        $desk->invite(['name' => 'One', 'email' => 'one@example.com', 'role_id' => $role], $this->owner());
        $this->assertSame(0, $desk->seatsLeft());

        $this->expectException(UserFacing::class);
        $this->expectExceptionMessage('Starter allows 2 team members');
        $desk->invite(['name' => 'Two', 'email' => 'two@example.com', 'role_id' => $role], $this->owner());
    }

    public function test_a_smaller_plan_keeps_what_is_there_but_stops_new_templates(): void
    {
        $this->agency();
        $this->actingAs($this->owner());
        $master = ItineraryTemplate::query()->masters()->first();
        $copy = fn () => $this->post(route('itineraries.templates.duplicate', $master));
        $own = fn () => ItineraryTemplate::query()->where('is_ready_made', false)->count();
        for ($i = 0; $i < 4; $i++) {
            $copy()->assertSessionHasNoErrors();
        }

        $this->onPlan('starter');
        $this->assertSame(4, $own());
        $copy()->assertSessionHasErrors('form');
        $this->assertSame(4, $own());

        ItineraryTemplate::query()->where('is_ready_made', false)->limit(2)->get()->each->delete();
        $copy()->assertSessionHasNoErrors();
    }

    public function test_a_paused_agency_can_only_open_its_billing_page(): void
    {
        $this->agency('growth', 'suspended');
        $this->actingAs($this->owner());

        $this->get(route('leads.index'))->assertRedirect(route('billing.show'));
        $this->post(route('leads.store'), [])->assertRedirect();
        $this->get(route('billing.show'))->assertOk();
    }

    public function test_travellers_can_still_pay_a_paused_agency(): void
    {
        $this->agency();
        $invoice = $this->bookedTrip()->invoices()->first();
        agency()->forceFill(['status' => 'suspended'])->save();

        $this->get(route('public.pay', $invoice->token))->assertOk();
        $this->get(route('public.enquiry', agency()->form_key))->assertInertia(fn ($page) => $page->where('open', false));
        $this->assertNotEmpty(app(Terms::class)->current()->lines);
    }
}
