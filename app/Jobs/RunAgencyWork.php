<?php

namespace App\Jobs;

use App\Services\Automation\ScheduledWork;
use App\Services\Platform\HealthCheck;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/**
 * The scheduled work of one agency. One job for each agency, so a slow or
 * broken one never holds up the rest.
 */
#[Tries(1)]
#[Timeout(280)]
class RunAgencyWork implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public function __construct(private readonly int $agencyId, private readonly string $work)
    {
        $this->onQueue('schedule');
    }

    public function uniqueId(): string
    {
        return "{$this->agencyId}-{$this->work}";
    }

    public function handle(ScheduledWork $work, HealthCheck $health): void
    {
        $health->beat('worker');
        $this->work === 'hourly' ? $work->hourly() : $work->everyFiveMinutes();
    }
}
