<?php

namespace Tests\Feature\Billing;

use App\Models\Agency;
use App\Models\Plan;
use App\Models\SubscriptionInvoice;
use App\Services\Billing\BillingDesk;
use App\Services\Platform\HealthCheck;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** The pages for the people who run TravelSetu. */
class PlatformTest extends TestCase
{
    public function test_agencies_never_see_the_platform_pages(): void
    {
        $agency = $this->agency();
        foreach ([route('platform.home'), route('platform.agencies.index'), route('platform.agencies.show', $agency), route('platform.plans.index')] as $url) {
            $this->actingAs($this->owner())->get($url)->assertForbidden();
        }
        $this->post(route('platform.agencies.suspend', $agency), ['reason' => 'x'])->assertForbidden();
    }

    public function test_admins_see_counts_and_no_travellers(): void
    {
        $agency = $this->agency();
        $this->lead(['name' => 'Secret Traveller']);
        $admin = $this->platformAdmin();
        $this->tenancy()->forget();

        $this->actingAs($admin)->get(route('platform.home'))->assertOk()->assertInertia(fn ($page) => $page->where('agencies', 1));
        $this->get(route('platform.agencies.show', $agency))->assertOk()->assertDontSee('Secret Traveller')->assertInertia(fn ($page) => $page->where('account.leads', 1));
        $this->get(route('platform.agencies.index', ['search' => $agency->name, 'status' => 'active']))->assertInertia(fn ($page) => $page->has('agencies.data', 1));
        $this->get(route('leads.index'))->assertRedirect(route('platform.home'));
    }

    public function test_more_trial_days_bring_an_agency_back(): void
    {
        $agency = $this->agency(status: 'trial');
        $this->travelTo('2027-02-24 21:00:00');
        app(BillingDesk::class)->runDaily();
        $this->assertSame('suspended', $agency->fresh()->status);

        $admin = $this->platformAdmin();
        $this->tenancy()->forget();
        $this->actingAs($admin)->patch(route('platform.agencies.update', $agency), ['trial_until' => '2027-02-24'])->assertSessionHasErrors('trial_until');
        $this->patch(route('platform.agencies.update', $agency), ['trial_until' => '2027-03-05'])->assertSessionHasNoErrors();
        $agency->refresh();
        $this->assertSame(['trial', null, '2027-03-05 18:29:59'], [$agency->status, $agency->suspended_by, $agency->trial_ends_at->toDateTimeString()]);
    }

    public function test_an_agency_that_pays_has_no_trial_to_extend(): void
    {
        $agency = $this->agency();
        $admin = $this->platformAdmin();
        $this->tenancy()->forget();
        $this->actingAs($admin)->patch(route('platform.agencies.update', $agency), ['trial_until' => '2027-03-05'])->assertSessionHasErrors('form');
    }

    public function test_moving_a_plan_withdraws_the_open_bill(): void
    {
        $agency = $this->agency('starter', 'trial');
        $agency->update(['trial_ends_at' => now()]);
        $desk = app(BillingDesk::class);
        $desk->subscription()->update(['current_period_end' => now()]);
        $desk->markPaid($desk->checkout($agency->plan, 'monthly', $this->owner()), 'sandbox');
        $this->travelTo('2027-03-06 21:00:00');
        $desk->runDaily();
        $admin = $this->platformAdmin();
        $scale = Plan::query()->where('code', 'scale')->sole();

        $this->actingAs($admin)->patch(route('platform.agencies.update', $agency), ['plan_id' => $scale->id])->assertSessionHasNoErrors();
        $this->assertSame(['paid', 'void'], SubscriptionInvoice::query()->orderBy('id')->pluck('status')->all());
        $this->enter($agency);
        $this->assertTrue(agency()->allows('white_label'));
        // Two hundred rupees of Starter are left, not nine hundred of Scale.
        $this->assertLessThan(300, $desk->unused());
        $desk->runDaily();
        $this->assertSame(9999.0, SubscriptionInvoice::query()->where('status', 'due')->sole()->amount);
    }

    public function test_a_plan_can_be_changed_and_hidden_but_agencies_keep_it(): void
    {
        $agency = $this->agency('starter');
        $admin = $this->platformAdmin();
        $starter = Plan::query()->where('code', 'starter')->sole();
        $form = $starter->only(['name', 'tagline', 'price_monthly', 'price_yearly', 'highlights', 'features', 'limits']) + ['is_public' => false];
        $this->tenancy()->forget();

        $this->actingAs($admin)->patch(route('platform.plans.update', $starter), ['price_monthly' => -5] + $form)->assertSessionHasErrors('price_monthly');
        $this->patch(route('platform.plans.update', $starter), ['price_monthly' => 2499] + $form)->assertSessionHasNoErrors();
        $this->get('/')->assertInertia(fn ($page) => $page->has('plans', 2));

        $this->enter($agency);
        $this->actingAs($this->owner())->get(route('billing.show'))->assertInertia(fn ($page) => $page->has('desk.plans', 3)->where('desk.plans.0.monthly', 2499));
        $this->assertSame(1, Agency::query()->where('plan_id', $starter->id)->count());
    }

    public function test_a_command_makes_the_first_admin(): void
    {
        $this->artisan('platform:admin', ['email' => 'root@example.com'])->expectsQuestion('Name', 'Root')->expectsQuestion('Password', 'a-long-password')->assertSuccessful();
        $this->post(route('login.store'), ['email' => 'root@example.com', 'password' => 'a-long-password'])->assertRedirect();
        $this->get(route('platform.home'))->assertOk();
    }

    public function test_the_overview_says_when_a_background_program_has_stopped(): void
    {
        $this->agency();
        $admin = $this->platformAdmin();
        $this->tenancy()->forget();
        $told = fn (string $word) => fn ($page) => $page->has('stopped', 1)->where('stopped.0', fn (string $text) => str_contains($text, $word));
        $this->actingAs($admin)->get(route('platform.home'))->assertInertia($told('scheduler'));

        $this->artisan('agencies:run minutes')->assertSuccessful();
        $this->get(route('platform.home'))->assertInertia(fn ($page) => $page->where('stopped', []));

        $this->travel(20)->minutes();
        Queue::fake();
        $this->artisan('agencies:run minutes')->assertSuccessful();
        $this->get(route('platform.home'))->assertInertia($told('queue worker'));
    }

    public function test_the_readiness_check_passes_only_when_everything_is_set(): void
    {
        $this->platformAdmin();
        $this->artisan('platform:check')->expectsOutputToContain('Set APP_ENV=production')->expectsOutputToContain('practice mode')->expectsOutputToContain('Not ready')->assertFailed();

        $public = sys_get_temp_dir().'/public-'.uniqid();
        mkdir("{$public}/storage", recursive: true);
        $this->app->usePublicPath($public);
        $this->app->detectEnvironment(fn () => 'production');
        config([
            'app.debug' => false, 'app.url' => 'https://app.example.com', 'session.secure' => true, 'queue.default' => 'database', 'mail.default' => 'smtp', 'mail.from.address' => 'hello@travelsetu.test',
            'travelsetu.billing.driver' => 'razorpay', 'travelsetu.billing.razorpay' => ['key' => 'k', 'secret' => 's', 'webhook_secret' => 'w'],
        ]);
        app(HealthCheck::class)->beat('scheduler');
        // RefreshDatabase owns the tables. Even with all other checks green this must fail.
        $this->artisan('platform:check')->expectsOutputToContain('Run tenancy:check')->expectsOutputToContain('Not ready: 1 to fix.')->assertFailed();

        // Simulate the restricted runtime login for the positive path only.
        $this->app->instance(HealthCheck::class, new class extends HealthCheck
        {
            protected function agenciesAreIsolated(): bool
            {
                return true;
            }
        });
        $this->artisan('platform:check')->expectsOutputToContain('Back that folder up')->expectsOutputToContain('Ready for real agencies')->assertSuccessful();

        rmdir("{$public}/storage");
        rmdir($public);
    }
}
