<?php

namespace Database\Seeders;

use App\Models\Agency;
use App\Models\User;
use App\Services\Agencies\AgencyProvisioner;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\Demo\BusinessPart;
use Database\Seeders\Demo\DailyPart;
use Database\Seeders\Demo\DemoData;
use Database\Seeders\Demo\EnquiryPart;
use Database\Seeders\Demo\HistoryPart;
use Database\Seeders\Demo\OpenPlans;
use Database\Seeders\Demo\OtherAgencies;
use Database\Seeders\Demo\TripPart;
use Illuminate\Database\Seeder;

/**
 * One full sample agency, DASU Holidays, built with the same services the app
 * uses, and four small ones for the admin area. Everything is made up: emails end in .example and the phone numbers
 * are not valid mobiles, so nothing here can reach a real person.
 *
 * Sign in with maya@dasuholidays.example and the password "password".
 */
class DemoSeeder extends Seeder
{
    public function run(AgencyProvisioner $provisioner, TenantContext $context): void
    {
        if (Agency::query()->where('slug', 'dasu-holidays')->exists()) {
            $this->command?->warn('The demo agency is already there. Run migrate:fresh --seed to rebuild it.');

            return;
        }

        // Messages are marked as sent right away, with the clock of the moment they belong to.
        config(['queue.default' => 'sync', 'mail.default' => 'array', 'travelsetu.billing.driver' => 'sandbox']);
        mt_srand(20261223);

        $this->platformAdmin();
        $owner = $provisioner->create(
            ['name' => 'Maya Kapoor', 'email' => 'maya@dasuholidays.example', 'password' => 'password', 'phone' => '+91 55500 20001'],
            ['name' => 'DASU Holidays', 'plan' => 'growth', 'city' => 'Kolkata', 'state' => 'West Bengal'],
        );

        $context->run($owner->agency_id, function () use ($owner) {
            $data = new DemoData;
            foreach ([BusinessPart::class, HistoryPart::class, EnquiryPart::class, TripPart::class, DailyPart::class, OpenPlans::class] as $part) {
                app($part)->run($data, $owner);
            }
            User::query()->update(['created_at' => now()->subYears(2)]);
        });
        app(OtherAgencies::class)->run();
    }

    private function platformAdmin(): void
    {
        $admin = new User(['name' => 'Platform Admin', 'email' => 'admin@travelsetu.example', 'password' => 'password']);
        $admin->forceFill(['is_platform_admin' => true, 'email_verified_at' => now()])->save();
    }
}
