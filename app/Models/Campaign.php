<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An ad campaign. Spend comes from campaign_stats. Leads, bookings and revenue
 * are counted from real leads, so the numbers always match the rest of the app.
 */
class Campaign extends TenantModel
{
    use SoftDeletes;

    protected $attributes = ['status' => 'draft', 'audience' => '{}', 'channels' => '[]', 'creative' => '{}'];

    protected function casts(): array
    {
        return [
            'audience' => 'array', 'channels' => 'array', 'creative' => 'array', 'budget_daily' => 'float',
            'budget_total' => 'float', 'starts_on' => 'date', 'ends_on' => 'date', 'judged_from' => 'date',
        ];
    }

    public function stats(): HasMany
    {
        return $this->hasMany(CampaignStat::class);
    }

    /** The same campaign on Meta Ads and Google Ads. */
    public function platforms(): HasMany
    {
        return $this->hasMany(PlatformCampaign::class)->chaperone();
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
