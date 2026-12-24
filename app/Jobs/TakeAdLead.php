<?php

namespace App\Jobs;

use App\Models\Integration;
use App\Services\Ads\AdLeads;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** Saves a lead from an ad form after the platform has had its answer. */
#[Tries(5)]
#[Backoff(5, 30, 120, 600)]
#[Timeout(60)]
class TakeAdLead implements ShouldQueue
{
    use Queueable;

    /** @param array<string, mixed> $found See AdPlatform::leads() */
    public function __construct(private readonly int $accountId, private readonly array $found)
    {
        $this->onQueue('messages');
    }

    public function handle(AdLeads $leads): void
    {
        $account = Integration::query()->find($this->accountId);
        $account && $leads->take($account, $this->found);
    }
}
