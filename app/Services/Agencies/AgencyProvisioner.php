<?php

namespace App\Services\Agencies;

use App\Models\AftersalesRule;
use App\Models\Agency;
use App\Models\AiService;
use App\Models\Automation;
use App\Models\Integration;
use App\Models\ItineraryTemplate;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\TeamChannel;
use App\Models\TermsVersion;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates an agency with everything it needs on day one: owner, roles,
 * automations, connections, payment terms, team channels and three starter
 * itineraries.
 */
class AgencyProvisioner
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  array{name: string, email: string, password: string, phone?: ?string}  $owner
     * @param  array{name: string, plan?: string, timezone?: string, city?: ?string, state?: ?string}  $business
     */
    public function create(array $owner, array $business): User
    {
        return DB::transaction(function () use ($owner, $business) {
            $plan = Plan::query()->where('code', $business['plan'] ?? 'growth')->first()
                ?? Plan::query()->where('is_public', true)->orderBy('sort')->firstOrFail();

            $agency = Agency::query()->create([
                'name' => $business['name'],
                'slug' => $this->freeSlug($business['name']),
                'prefix' => $this->prefix($business['name']),
                'plan_id' => $plan->id,
                'status' => 'trial',
                'trial_ends_at' => now()->addDays(config('travelsetu.trial_days')),
                'timezone' => $business['timezone'] ?? 'Asia/Kolkata',
                'city' => $business['city'] ?? null,
                'state' => $business['state'] ?? null,
                'support_email' => $owner['email'],
                'support_phone' => $owner['phone'] ?? null,
                'form_key' => Str::random(32),
            ]);

            return $this->context->run($agency, function () use ($agency, $owner, $plan) {
                $roles = $this->createRoles();

                $user = new User([
                    'name' => $owner['name'],
                    'email' => $owner['email'],
                    'password' => $owner['password'],
                    'phone' => $owner['phone'] ?? null,
                    'role_id' => $roles['owner']->id,
                ]);
                $user->save();
                $agency->update(['owner_id' => $user->id]);

                Subscription::query()->create([
                    'plan_id' => $plan->id,
                    'status' => 'trialing',
                    'amount' => $plan->price_monthly,
                    'current_period_start' => now(),
                    'current_period_end' => $agency->trial_ends_at,
                ]);

                $this->createDefaults($user);

                return $user;
            });
        });
    }

    /** @return array<string, Role> */
    private function createRoles(): array
    {
        $roles = [];
        $sort = 0;
        foreach (config('travelsetu.roles') as $key => $role) {
            $roles[$key] = Role::query()->create([
                'key' => $key,
                'name' => $role['name'],
                'rights' => $role['rights'] === '*' ? [] : $role['rights'],
                'is_system' => true,
                'sort' => $sort++,
            ]);
        }

        return $roles;
    }

    /**
     * The lists that are the same for every agency: automations, connections
     * and AI services. After an update it runs for the agencies we already
     * have (agencies:refresh). New entries come in, and what an agency has
     * chosen itself stays.
     */
    public function refresh(): void
    {
        foreach (array_values(config('travelsetu.automations')) as $i => $row) {
            $rule = Automation::query()->firstOrNew(['key' => $row['key']], ['enabled' => $row['enabled']]);
            $rule->fill(['area' => $row['area'], 'group' => $row['group'], 'when_text' => $row['when'], 'then_text' => $row['then'], 'sort' => $i, 'config' => $rule->config + ($row['config'] ?? [])])->save();
        }

        foreach (config('travelsetu.integrations') as $provider => $definition) {
            // The enquiry form is a page of our own, so it is open from the first day.
            $isOurs = $provider === 'website_form';
            Integration::query()->firstOrCreate(['provider' => $provider], ['category' => $definition['category'], 'status' => $isOurs ? 'connected' : 'disconnected', 'checked_at' => $isOurs ? now() : null]);
        }

        foreach (config('travelsetu.ai_services') as $row) {
            AiService::query()->firstOrCreate(['key' => $row['key']], $row);
        }
    }

    private function createDefaults(User $owner): void
    {
        $this->refresh();

        foreach (config('travelsetu.aftersales_rules') as $row) {
            AftersalesRule::query()->create($row + ['type' => 'auto']);
        }

        TermsVersion::query()->create(['version' => 1, 'lines' => config('travelsetu.terms'), 'published_by' => $owner->id]);

        foreach (config('travelsetu.team_channels') as $row) {
            TeamChannel::query()->create($row + ['kind' => 'team', 'created_by' => $owner->id]);
        }

        $starters = json_decode(file_get_contents(database_path('data/starter-itineraries.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($starters as $row) {
            ItineraryTemplate::query()->create($row + ['is_ready_made' => true, 'created_by' => $owner->id]);
        }
    }

    private function freeSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'agency', 40, '');
        $slug = $base;
        for ($i = 2; Agency::query()->withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /** Short code used in references, for example DASU-2026-0008. */
    private function prefix(string $name): string
    {
        $word = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', explode(' ', trim($name))[0]) ?? '');

        return substr($word, 0, 5) ?: 'TS';
    }
}
