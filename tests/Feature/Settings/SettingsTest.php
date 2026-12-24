<?php

namespace Tests\Feature\Settings;

use App\Models\ActivityLog;
use App\Models\BankAccount;
use App\Models\PriceItem;
use App\Models\TermsVersion;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
    }

    private function save(string $section, mixed $values)
    {
        return $this->actingAs($this->owner())->patch(route('settings.update'), ['section' => $section, 'values' => $values]);
    }

    public function test_every_tab_opens(): void
    {
        $this->actingAs($this->owner());
        foreach (['connections', 'marketing', 'ads', 'booking', 'pricing', 'itinerary', 'automations', 'ai', 'team', 'plan', 'other'] as $tab) {
            $this->get(route('settings.show', $tab))->assertOk()->assertInertia(fn ($page) => $page->where('tab', $tab)->has('desk'));
        }
        $this->get(route('settings.show', 'nothing'))->assertNotFound();
    }

    public function test_working_hours_are_checked_and_kept_in_order(): void
    {
        $values = ['reminder_hours' => [1, 24, 3], 'closed_dates' => ['2027-05-02', '2027-03-04'], 'slot_minutes' => '45'] + agency()->setting('booking');
        $this->save('booking', ['closes_at' => '09:00'] + $values)->assertSessionHasErrors('values.closes_at');
        $this->save('booking', ['working_days' => []] + $values)->assertSessionHasErrors('values.working_days');
        $this->save('booking', $values)->assertSessionHasNoErrors();
        $this->assertSame([[24, 3, 1], ['2027-03-04', '2027-05-02'], 45], [agency()->setting('booking.reminder_hours'), agency()->setting('booking.closed_dates'), agency()->setting('booking.slot_minutes')]);
    }

    public function test_leads_can_go_to_one_person_of_this_agency(): void
    {
        $values = ['routing' => 'person'] + agency()->setting('leads');
        $mine = agency();
        $this->agency();
        $stranger = $this->member();
        $this->enter($mine);

        $this->save('leads', ['routing_user_id' => $stranger->id] + $values)->assertSessionHasErrors('values.routing_user_id');
        $this->save('leads', $values)->assertSessionHasErrors('values.routing_user_id');
        $member = $this->member();
        $this->save('leads', ['routing_user_id' => $member->id] + $values)->assertSessionHasNoErrors();
        $this->assertSame($member->id, $this->lead()->assigned_to);
    }

    public function test_the_home_currency_is_fixed_once_there_are_invoices(): void
    {
        $this->save('currency', 'BTN')->assertSessionHasNoErrors();
        $this->assertSame('BTN', agency()->currency);
        $this->save('currency', 'XXX')->assertSessionHasErrors('values');

        $this->bookedTrip();
        $this->save('currency', 'INR')->assertSessionHasErrors('form');
        $this->assertSame('BTN', agency()->currency);
    }

    public function test_unknown_sections_change_nothing(): void
    {
        $before = agency()->settings;
        $this->save('billing', ['plan' => 'scale'])->assertSessionHasErrors('section');
        $this->save('tax', ['enabled' => true, 'gst_percent' => 5, 'sac' => '9985', 'prices_include_tax' => false, 'secret' => 'x'])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('secret', agency()->settings['tax']);
        $this->assertSame($before['funnel'] ?? null, agency()->settings['funnel'] ?? null);
    }

    public function test_new_terms_are_a_new_version(): void
    {
        $this->actingAs($this->owner())->post(route('settings.terms'), ['lines' => ['Pay on time.', ' ', 'No refunds in the last week.']])->assertSessionHasNoErrors();
        $this->post(route('settings.terms'), ['lines' => ['Pay on time.', 'No refunds in the last week.']]);
        $this->post(route('settings.terms'), ['lines' => ['  ']])->assertSessionHasErrors();
        $this->assertSame([1, 2], TermsVersion::query()->orderBy('version')->pluck('version')->all());
        $this->assertSame(['Pay on time.', 'No refunds in the last week.'], TermsVersion::query()->latest('version')->first()->lines);
    }

    public function test_a_price_waits_for_a_checker(): void
    {
        $price = ['name' => 'Bhutan 5N', 'category' => 'package', 'destination' => 'Bhutan', 'nights' => 5, 'unit' => 'person', 'price' => 41000];
        $this->actingAs($this->personWith('settings', 2))->post(route('settings.prices.store'), $price)->assertSessionHasNoErrors();
        $item = PriceItem::query()->where('name', 'Bhutan 5N')->sole();
        $this->assertSame('draft', $item->status);
        $this->post(route('settings.prices.approve', $item))->assertForbidden();

        $checker = $this->personWith('settings', 3);
        $this->actingAs($checker)->post(route('settings.prices.approve', $item))->assertSessionHasNoErrors();
        $this->assertSame(['approved', $checker->id], [$item->fresh()->status, $item->fresh()->approved_by]);

        // A maker who changes an approved price sends it back.
        $this->actingAs($this->personWith('settings', 2))->patch(route('settings.prices.update', $item), ['price' => 100] + $price);
        $this->assertSame('draft', $item->fresh()->status);
    }

    public function test_bank_details_need_the_password_and_stay_hidden(): void
    {
        $bank = ['bank_name' => 'HDFC Bank', 'account_name' => 'Hill Trails', 'account_number' => '5010 0123 4567', 'ifsc' => 'hdfc0000123'];
        $this->actingAs($this->owner())->post(route('account.banks.store'), $bank)->assertRedirect(route('password.confirm'));
        $this->assertSame(0, BankAccount::query()->count());

        $this->withSession(['auth.password_confirmed_at' => now()->getTimestamp()]);
        $this->post(route('account.banks.store'), ['ifsc' => 'HDFC123'] + $bank)->assertSessionHasErrors('ifsc');
        $this->post(route('account.banks.store'), $bank)->assertSessionHasNoErrors();
        $saved = BankAccount::query()->sole();
        $this->assertSame(['4567', true, 'HDFC0000123', '501001234567'], [$saved->account_last4, $saved->is_primary, $saved->ifsc, $saved->account_number]);
        $this->assertStringNotContainsString('501001234567', $saved->getRawOriginal('account_number'));
        $this->get(route('account.show', 'payouts'))->assertOk()->assertDontSee('501001234567');

        $this->patch(route('account.banks.update', $saved), ['account_number' => '', 'branch' => 'Siliguri'] + $bank)->assertSessionHasNoErrors();
        $this->assertSame(['501001234567', 'Siliguri'], [$saved->fresh()->account_number, $saved->fresh()->branch]);
        $this->assertTrue(ActivityLog::query()->where('action', 'bank.added')->exists());
        $this->actingAs($this->personWith('payments', 1))->patch(route('account.banks.update', $saved), $bank)->assertForbidden();
    }

    public function test_the_main_bank_account_is_always_one(): void
    {
        $this->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])->actingAs($this->owner());
        foreach (['111111', '222222'] as $number) {
            $this->post(route('account.banks.store'), ['bank_name' => 'Bank', 'account_name' => 'Us', 'account_number' => $number]);
        }
        [$first, $second] = BankAccount::query()->orderBy('id')->get()->all();
        $this->patch(route('account.banks.update', $second), ['make_primary' => true])->assertSessionHasNoErrors();
        $this->assertSame([false, true], [$first->fresh()->is_primary, $second->fresh()->is_primary]);
        $this->delete(route('account.banks.destroy', $second));
        $this->assertTrue($first->fresh()->is_primary);
    }

    public function test_the_ai_budget_and_tone_are_saved(): void
    {
        $this->save('ai', ['tone' => 'Short and warm.', 'monthly_budget' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['Short and warm.', null], [agency()->setting('ai.tone'), agency()->setting('ai.monthly_budget')]);
    }
}
