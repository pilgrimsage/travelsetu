<?php

namespace App\Console\Commands;

use App\Models\Agency;
use App\Services\Agencies\AgencyProvisioner;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('agencies:refresh')]
#[Description('Give every agency the automations, connections and AI services that an update brought. Run it after each deploy')]
class RefreshAgencies extends Command
{
    public function handle(TenantContext $context, AgencyProvisioner $provisioner): int
    {
        $failed = 0;
        foreach (Agency::query()->orderBy('id')->pluck('id') as $id) {
            try {
                $context->run($id, fn () => $provisioner->refresh());
            } catch (Throwable $e) {
                // The others still get theirs. It can be run again as often as needed.
                report($e);
                $this->error("Agency {$id}: {$e->getMessage()}");
                $failed++;
            }
        }
        $this->info('Done.');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
