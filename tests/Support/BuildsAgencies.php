<?php

namespace Tests\Support;

use App\Enums\Channel;
use App\Models\Agency;
use App\Models\Integration;
use App\Models\ItineraryTemplate;
use App\Models\ItineraryVersion;
use App\Models\Lead;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Trip;
use App\Models\User;
use App\Services\Agencies\AgencyProvisioner;
use App\Services\Itineraries\ItineraryBuilder;
use App\Services\Leads\LeadIntake;
use App\Services\Payments\Bookings;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Support\Str;

/**
 * Makes agencies, people, leads and trips the same way the app does, through
 * its services. After agency() the test works inside that agency.
 */
trait BuildsAgencies
{
    protected function tenancy(): TenantContext
    {
        return app(TenantContext::class);
    }

    /** A new agency. Growth has everything but the Scale extras. */
    protected function agency(string $plan = 'growth', string $status = 'active'): Agency
    {
        $name = 'Agency '.Str::random(6);
        $this->tenancy()->forget();
        $owner = app(AgencyProvisioner::class)->create(
            ['name' => 'Asha Rao', 'email' => Str::slug($name).'@example.com', 'password' => 'password', 'phone' => '+91 55500 10001'],
            ['name' => $name, 'plan' => $plan, 'state' => 'West Bengal'],
        );
        $agency = Agency::query()->findOrFail($owner->agency_id);
        $agency->forceFill(['status' => $status] + ($status === 'trial' ? [] : ['trial_ends_at' => null]))->save();
        $this->tenancy()->system(fn () => $owner->forceFill(['email_verified_at' => now()])->save());

        return $this->enter($agency);
    }

    /** Work inside this agency from here on, with fresh values. */
    protected function enter(Agency $agency): Agency
    {
        $agency = Agency::query()->with('plan')->findOrFail($agency->id);
        $this->tenancy()->set($agency);

        return $agency;
    }

    protected function inside(Agency $agency, Closure $work): mixed
    {
        return $this->tenancy()->run($agency, $work);
    }

    protected function onPlan(string $plan): void
    {
        $agency = agency();
        $agency->forceFill(['plan_id' => Plan::query()->where('code', $plan)->value('id')])->save();
        $this->enter($agency);
    }

    protected function owner(): User
    {
        return User::query()->with('role')->findOrFail(agency()->owner_id);
    }

    /** @param  array<string, int>|null  $rights  rights of their own, page => 0 to 3 */
    protected function member(string $role = 'sales_agent', ?array $rights = null): User
    {
        $user = new User(['name' => fake()->name(), 'email' => Str::random(10).'@example.com', 'password' => 'password', 'role_id' => Role::query()->where('key', $role)->value('id'), 'rights' => $rights]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return User::query()->with('role')->findOrFail($user->id);
    }

    /** Someone with one right only. */
    protected function personWith(string $page, int $level): User
    {
        return $this->member(rights: [$page => $level]);
    }

    protected function platformAdmin(): User
    {
        return $this->tenancy()->system(function () {
            $user = new User(['name' => 'Platform Admin', 'email' => 'admin@example.com', 'password' => 'password']);
            $user->forceFill(['is_platform_admin' => true, 'email_verified_at' => now()])->save();

            return $user->fresh();
        });
    }

    protected function lead(array $data = []): Lead
    {
        return app(LeadIntake::class)->capture($data + [
            'name' => 'Priya Nair', 'phone' => '+91 55500 '.random_int(20000, 99999), 'channel' => Channel::WhatsApp, 'destination' => 'Bhutan',
            'travel_date' => '2027-04-20', 'nights' => 5, 'adults' => 2, 'children' => 0, 'budget_per_person' => 40000,
            'pickup' => 'Bagdogra Airport', 'drop_off' => 'Bagdogra Airport', 'hotel_category' => '3 Star',
        ]);
    }

    /** Practise mode for a connection: everything works and nothing leaves the server. */
    protected function practise(string ...$providers): void
    {
        Integration::query()->whereIn('provider', $providers)->update(['status' => 'sandbox']);
    }

    /** A plan with a typed price, ready to send. */
    protected function draftFor(Lead $lead, float $perPerson = 42000): ItineraryVersion
    {
        $builder = app(ItineraryBuilder::class);
        $version = $builder->start(ItineraryTemplate::query()->masters()->firstOrFail(), $lead);

        return $builder->save($version, ['base_price' => $perPerson]);
    }

    protected function bookedTrip(array $data = [], ?Lead $lead = null): Trip
    {
        $lead ??= $this->lead();

        return app(Bookings::class)->confirm($lead, $data + [
            'title' => 'Bhutan, five nights', 'starts_on' => '2027-04-20', 'nights' => 5, 'adults' => 2, 'total' => 84000, 'advance' => 25200,
        ])->fresh();
    }
}
