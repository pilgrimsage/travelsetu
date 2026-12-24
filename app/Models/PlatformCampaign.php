<?php

namespace App\Models;

use App\Services\Ads\AdPlatforms;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;

/**
 * A campaign as it runs on an ad platform. The platform decides about status
 * and note, AdSync writes them down.
 */
class PlatformCampaign extends TenantModel
{
    /** Still to be made, or being checked, or showing. These can be paused. */
    public const ALIVE = ['waiting', 'review', 'active', 'refused', 'stopped'];

    protected $attributes = ['status' => 'waiting', 'parts' => '{}', 'is_practice' => false];

    protected function casts(): array
    {
        return ['parts' => 'array', 'budget_daily' => 'float', 'budget_total' => 'float', 'is_practice' => 'boolean', 'seen_at' => 'datetime'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class)->withTrashed();
    }

    /** It exists on the platform, so it can be paused and changed there. */
    public function scopeMade(Builder $query): void
    {
        $query->whereNotNull('external_id');
    }

    /** TravelSetu made this one. Others were made on the platform and read from there. */
    public function isOurs(): bool
    {
        return isset($this->parts['ours']);
    }

    /** Where people see it. Facebook and Instagram share an ad account, and an ad may be for one of them only. */
    public function place(): string
    {
        $channels = array_intersect(array_keys(AdPlatforms::CHANNELS, $this->provider, true), $this->campaign->channels);

        return $this->provider === 'google_ads' ? 'Google' : Arr::join(array_map(fn (string $channel) => AdPlatforms::NAMES[$channel], $channels), ', ', ' and ');
    }

    /** Make a part, and remember its id at once. A second try then never makes the same thing twice. */
    public function part(string $name, Closure $make): mixed
    {
        return $this->parts[$name] ?? tap($make(), fn (mixed $id) => $this->update(['parts' => [$name => $id] + $this->parts]));
    }

    /** Something the agency should know about how it was made. A look at the platform does not wipe it out. */
    public function remark(string $text): void
    {
        $said = $this->parts['remarks'] ?? [];
        in_array($text, $said, true) || $this->update(['parts' => ['remarks' => [...$said, $text]] + $this->parts]);
    }
}
