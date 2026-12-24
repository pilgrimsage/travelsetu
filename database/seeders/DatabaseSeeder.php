<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Plans are needed everywhere. The demo agency is only for trying the app
     * out, so it never goes into production by accident.
     */
    public function run(): void
    {
        $this->call(PlanSeeder::class);

        if (! app()->isProduction()) {
            $this->call(DemoSeeder::class);
        }
    }
}
