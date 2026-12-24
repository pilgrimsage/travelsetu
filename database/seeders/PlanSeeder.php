<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * Puts the plans from config/travelsetu.php into the database. Safe to run
 * again: plans that exist are left as the platform admin edited them.
 */
class PlanSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('travelsetu.plans') as $i => $plan) {
            Plan::query()->firstOrCreate(['code' => $plan['code']], $plan + ['sort' => $i]);
        }
    }
}
