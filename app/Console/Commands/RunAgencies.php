<?php

namespace App\Console\Commands;

use App\Jobs\RunAgencyWork;
use App\Models\Agency;
use App\Services\Platform\HealthCheck;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('agencies:run {work : "minutes" or "hourly"} {--agency= : Only this agency id} {--now : Do it here instead of on the queue}')]
#[Description('Run the timed work (reminders, follow-ups, after-sales, billing) for every working agency')]
class RunAgencies extends Command
{
    public function handle(TenantContext $context, HealthCheck $health): int
    {
        $work = $this->argument('work');
        if (! in_array($work, ['minutes', 'hourly'], true)) {
            $this->error('Use "minutes" or "hourly".');

            return self::INVALID;
        }

        $health->beat('scheduler');
        $ids = Agency::query()->whereIn('status', Agency::WORKING)->when($this->option('agency'), fn ($q, $id) => $q->where('id', $id))->pluck('id');
        foreach ($ids as $id) {
            $context->run($id, fn () => $this->option('now') ? RunAgencyWork::dispatchSync($id, $work) : RunAgencyWork::dispatch($id, $work));
        }
        $this->info("{$ids->count()} agencies.");

        return self::SUCCESS;
    }
}
