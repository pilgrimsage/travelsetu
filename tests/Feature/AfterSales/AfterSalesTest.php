<?php

namespace Tests\Feature\AfterSales;

use App\Models\AftersalesRule;
use App\Models\Customer;
use App\Models\Outreach;
use App\Models\Trip;
use App\Services\AfterSales\AfterSales;
use App\Services\Payments\Cashier;
use Tests\TestCase;

/** Messages after a trip: once, at a decent hour, and never to someone who said no. */
class AfterSalesTest extends TestCase
{
    private AfterSales $desk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->practise('whatsapp', 'email');
        $this->desk = app(AfterSales::class);
        AftersalesRule::query()->update(['enabled' => false]);
    }

    private function rule(array $trigger, array $data = []): AftersalesRule
    {
        $rule = AftersalesRule::query()->create($data + ['name' => 'Test rule', 'type' => 'auto', 'trigger' => $trigger, 'channel' => 'whatsapp', 'message' => 'Hi {name}, how was {dest}?', 'enabled' => true]);
        $rule->newQuery()->whereKey($rule->id)->toBase()->update(['updated_at' => now()->subDay()]);

        return $rule->fresh();
    }

    private function backSince(string $day, array $customer = []): Customer
    {
        $trip = $this->bookedTrip(['advance' => 84000]);
        app(Cashier::class)->record($trip->invoices()->sole(), 84000, 'upi');
        Trip::query()->whereKey($trip->id)->update(['starts_on' => '2024-01-01', 'ends_on' => $day, 'status' => 'completed']);
        $trip->customer->update($customer);

        return $trip->customer->fresh();
    }

    public function test_a_thank_you_goes_out_once_after_the_trip(): void
    {
        $this->rule(['kind' => 'after_trip', 'days' => 2]);
        $customer = $this->backSince('2027-02-08');
        $this->backSince('2027-02-10');

        $this->assertSame(1, $this->desk->runDue());
        $this->assertSame(0, $this->desk->runDue());
        $this->travel(1)->days();
        $this->desk->runDue();
        $sent = Outreach::query()->where('customer_id', $customer->id)->sole();
        $this->assertSame('Hi Priya, how was Bhutan?', $sent->body);
    }

    public function test_nothing_goes_out_at_night(): void
    {
        $this->rule(['kind' => 'after_trip', 'days' => 2]);
        $this->backSince('2027-02-08');
        foreach (['2027-02-10 03:00', '2027-02-10 16:00'] as $utc) {
            $this->travelTo("{$utc}:00");
            $this->assertSame(0, $this->desk->runDue());
        }
        $this->travelTo('2027-02-10 09:00:00');
        $this->assertSame(1, $this->desk->runDue(), 'Later the same day is fine, for example after a restart.');
    }

    public function test_birthdays_are_greeted_every_year(): void
    {
        $this->rule(['kind' => 'on_day', 'occasion' => 'birthday'], ['message' => 'Happy birthday, {name}!']);
        $this->backSince('2026-06-01', ['born_on' => '1990-02-10']);
        $this->backSince('2026-06-01', ['born_on' => '1990-02-11']);

        $this->assertSame(1, $this->desk->runDue());
        $this->travelTo('2028-02-10 06:00:00');
        $this->assertSame(1, $this->desk->runDue());
        $this->assertSame(2, Outreach::query()->where('status', 'sent')->count());
    }

    public function test_someone_who_said_stop_gets_no_offers(): void
    {
        $rule = $this->rule(['kind' => 'quiet', 'months' => 12]);
        $customer = $this->backSince('2026-01-15');
        $customer->update(['marketing_paused_at' => now()]);
        $this->assertSame(0, $this->desk->run($rule));

        $this->actingAs($this->owner())->post(route('customers.offer', $customer), ['channel' => 'whatsapp', 'message' => 'Hello'])->assertSessionHasErrors('form');
        $this->assertSame(0, Outreach::query()->count());
    }

    public function test_one_offer_a_month_and_none_while_we_are_talking(): void
    {
        $first = $this->rule(['kind' => 'quiet', 'months' => 12]);
        $second = $this->rule(['kind' => 'quiet', 'months' => 11], ['name' => 'Another']);
        $this->backSince('2026-01-15');
        $this->assertSame([1, 0], [$this->desk->run($first), $this->desk->run($second)]);

        $busy = $this->backSince('2026-01-15');
        $this->lead(['phone' => $busy->phone, 'destination' => 'Bali']);
        $this->assertSame(0, $this->desk->run($first));
    }

    public function test_a_big_group_is_reached_completely(): void
    {
        $rule = $this->rule(['kind' => 'quiet', 'months' => 12]);
        $customer = $this->backSince('2026-01-15');
        $trip = Trip::query()->where('customer_id', $customer->id)->sole();
        for ($i = 0; $i < 205; $i++) {
            $copy = Customer::query()->create(['name' => "Person {$i}", 'phone' => '+91 55501 '.(10000 + $i)]);
            Trip::query()->toBase()->insert(['customer_id' => $copy->id, 'lead_id' => null, 'ref' => "T{$i}", 'portal_token' => "t{$i}", 'checklist' => '{}', 'document_rules' => '{}', 'wants' => '{}', 'emergency_contacts' => '[]'] + array_diff_key($trip->getAttributes(), ['id' => 1]));
        }
        $this->assertSame(206, $this->desk->run($rule));
    }

    public function test_a_one_time_message_that_is_days_late_is_not_sent(): void
    {
        $this->backSince('2026-06-01');
        $late = $this->rule(['kind' => 'date', 'date' => '2027-02-01', 'time' => '10:00'], ['type' => 'once']);
        $due = $this->rule(['kind' => 'date', 'date' => '2027-02-10', 'time' => '11:00'], ['type' => 'once', 'message' => 'Losar offer']);

        $this->assertSame(1, $this->desk->runDue());
        $this->assertSame([false, null], [$late->fresh()->enabled, $late->fresh()->completed_at]);
        $this->assertNotNull($due->fresh()->completed_at);
    }

    public function test_whatsapp_wording_that_starts_or_ends_with_a_blank_is_refused(): void
    {
        $this->actingAs($this->owner());
        $rule = ['name' => 'A year later', 'type' => 'auto', 'segment' => 'quiet_12', 'channel' => 'whatsapp', 'trigger' => ['kind' => 'quiet', 'months' => 12]];
        $this->post(route('aftersales.store'), $rule + ['message' => '{name}, it has been a year.'])->assertSessionHasErrors('message');
        $this->post(route('aftersales.store'), $rule + ['message' => 'Shall we plan {dest}'])->assertSessionHasErrors('message');
        $this->post(route('aftersales.store'), $rule + ['message' => 'Hello {name}, it has been a year since {dest}.'])->assertSessionHasNoErrors();
        $this->post(route('aftersales.store'), ['channel' => 'email', 'message' => '{name}, it has been a year.'] + $rule)->assertSessionHasNoErrors();

        foreach (config('travelsetu.aftersales_rules') as $own) {
            $this->assertFalse($own['channel'] === 'whatsapp' && preg_match('/^\{|\}$/', $own['message']) === 1, $own['key']);
        }
    }
}
