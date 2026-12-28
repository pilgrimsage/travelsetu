<?php

namespace App\Console\Commands;

use App\Support\Tenancy\MySqlTenancy;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Run this after every migration and in CI. It fails when a tenant table is
 * not protected, or when the database user could read past the protection.
 */
#[Signature('tenancy:check')]
#[Description('Check that every table with an agency_id is protected by agency views')]
class CheckTenancy extends Command
{
    public function handle(): int
    {
        $open = MySqlTenancy::unprotected();
        $bypass = MySqlTenancy::roleBypasses();

        foreach ($open as $table) {
            $this->error("Missing or unprotected tenant view for {$table}.");
        }
        if ($bypass) {
            $this->error('Use a separate runtime login without access to the underlying tenant tables.');
        }
        if ($open === [] && ! $bypass) {
            $this->info('Every tenant table is protected.');

            return self::SUCCESS;
        }

        return self::FAILURE;
    }
}
