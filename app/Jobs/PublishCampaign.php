<?php

namespace App\Jobs;

use App\Models\PlatformCampaign;
use App\Services\Ads\AdDesk;
use App\Services\Ads\AdFailed;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Throwable;

/** Puts one campaign in one ad account. That takes ten calls or more, so nobody waits for it. */
#[Tries(5)]
#[Timeout(240)]
class PublishCampaign implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Seconds until each new try, for when a platform is busy. */
    private const WAITS = [30, 120, 300, 900];

    public int $uniqueFor = 3600;

    public function __construct(private readonly int $copyId) {}

    public function uniqueId(): string
    {
        return (string) $this->copyId;
    }

    public function handle(AdDesk $desk): void
    {
        $copy = PlatformCampaign::query()->with('campaign')->find($this->copyId);
        if ($copy === null) {
            return;
        }
        try {
            $desk->publish($copy);
        } catch (AdFailed $e) {
            $wait = self::WAITS[$this->attempts() - 1] ?? null;
            $e->canRetry && $wait !== null ? $this->release($wait) : $desk->failed($copy, $e->getMessage());
        }
    }

    /** A fault of ours. The person has to see that the ad is not running. */
    public function failed(?Throwable $e): void
    {
        $copy = PlatformCampaign::query()->with('campaign')->find($this->copyId);
        $copy && app(AdDesk::class)->failed($copy, 'Something went wrong on our side. Try again.');
    }
}
