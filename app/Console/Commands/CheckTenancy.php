<?php

namespace App\Console\Commands;

use App\Support\Tenancy\Rls;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Run this after every migration and in CI. It fails when a tenant table is
 * not protected, or when the database user could read past the protection.
 */
#[Signature('tenancy:check')]
#[Description('Check that every table with an agency_id is protected by row-level security')]
class CheckTenancy extends Command
{
    public function handle(): int
    {
        $open = Rls::unprotected();
        $bypass = Rls::roleBypasses();

        foreach ($open as $table) {
            $this->error("Table {$table} has an agency_id but no row-level security. Add it to Rls::protect() in its migration.");
        }
        if ($bypass) {
            $this->error('The database user is a superuser or has BYPASSRLS. Use a normal user for the app.');
        }
        if ($open === [] && ! $bypass) {
            $this->info('Every tenant table is protected.');

            return self::SUCCESS;
        }

        return self::FAILURE;
    }
}
