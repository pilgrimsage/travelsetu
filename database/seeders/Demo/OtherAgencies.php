<?php

namespace Database\Seeders\Demo;

use App\Models\Agency;
use App\Models\Lead;
use App\Models\Plan;
use App\Services\Agencies\AgencyProvisioner;
use App\Services\Billing\BillingDesk;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

/**
 * Four small agencies next to DASU Holidays, one in each state. They give the
 * admin area something to show, and prove that agencies never see each other.
 */
class OtherAgencies
{
    /** name, owner, city, state, plan, status, joined days ago */
    private const LIST = [
        ['Himalaya Trails', 'Tenzin Dorji', 'Siliguri', 'West Bengal', 'starter', 'trial', 10],
        ['Coastline Journeys', 'Anita Fernandes', 'Panaji', 'Goa', 'starter', 'active', 72],
        ['Royal Desert Tours', 'Vikas Rathore', 'Jaipur', 'Rajasthan', 'scale', 'active', 131],
        ['Backwater Holidays', 'Lekha Menon', 'Kochi', 'Kerala', 'growth', 'suspended', 40],
    ];

    public function __construct(private readonly AgencyProvisioner $provisioner, private readonly TenantContext $context, private readonly BillingDesk $billing) {}

    public function run(): void
    {
        foreach (self::LIST as $i => [$name, $person, $city, $state, $plan, $status, $daysAgo]) {
            $domain = str($name)->slug('').'.example';
            $joined = now()->subDays($daysAgo);
            $owner = $this->provisioner->create(
                ['name' => $person, 'email' => str($person)->before(' ')->lower()."@{$domain}", 'password' => 'password', 'phone' => '+91 55500 3000'.($i + 1)],
                ['name' => $name, 'plan' => $plan, 'city' => $city, 'state' => $state],
            );
            $this->context->run($owner->agency_id, fn (Agency $agency) => $this->age($agency, $joined, $status));
            $owner->forceFill(['created_at' => $joined, 'email_verified_at' => $joined, 'last_seen_at' => $status === 'suspended' ? $joined->addDays(12) : now()->subHours(3 * $i + 2)])->saveQuietly();
        }
    }

    private function age(Agency $agency, CarbonImmutable $joined, string $status): void
    {
        $agency->forceFill(['created_at' => $joined, 'trial_ends_at' => $joined->addDays(config('travelsetu.trial_days'))])->save();
        $this->billing->subscription()->update(['current_period_start' => $joined, 'current_period_end' => $agency->trial_ends_at]);
        foreach (['Bali', 'Kerala', 'Dubai'] as $i => $destination) {
            Lead::query()->create(['ref' => "{$agency->prefix}-2026-000".($i + 1), 'name' => 'Sample Traveller '.($i + 1), 'phone' => '+91 55500 4'.str_pad((string) ($agency->id * 10 + $i), 4, '0', STR_PAD_LEFT), 'channel' => 'whatsapp', 'destination' => $destination, 'adults' => 2]);
        }
        if ($status === 'active') {
            $this->billing->checkout(Plan::query()->findOrFail($agency->plan_id), 'monthly', $agency->owner);
            $this->billing->markPaid($this->billing->subscription()->invoices()->latest('id')->firstOrFail(), 'sandbox', 'demo');
        }
        if ($status === 'suspended') {
            $this->billing->runDaily();
        }
    }
}
