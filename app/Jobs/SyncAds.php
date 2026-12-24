<?php

namespace App\Jobs;

use App\Services\Ads\AdSync;
use App\Services\Marketing\AdRules;
use App\Services\Marketing\Audiences;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** One look at the ad accounts of an agency: fresh groups go in, fresh numbers come out, and then the rules judge them. */
#[Tries(1)]
#[Timeout(280)]
class SyncAds implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public function __construct(private readonly int $agencyId, private readonly bool $isAsked = false)
    {
        $this->onQueue('schedule');
    }

    public function uniqueId(): string
    {
        return (string) $this->agencyId;
    }

    public function handle(Audiences $audiences, AdSync $sync, AdRules $rules): void
    {
        $audiences->fill();
        $sync->run($this->isAsked);
        $rules->run();
    }
}
