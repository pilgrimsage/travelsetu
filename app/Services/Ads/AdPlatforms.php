<?php

namespace App\Services\Ads;

use App\Models\Integration;
use App\Services\Ads\Google\GoogleAds;
use App\Services\Ads\Meta\MetaAds;
use Illuminate\Support\Collection;

/** Finds the ad account and the class that talks to it. */
class AdPlatforms
{
    /** The ad account that shows each kind of ad. */
    public const CHANNELS = ['facebook' => 'meta_ads', 'instagram' => 'meta_ads', 'google' => 'google_ads'];

    /** The connection in Settings behind every channel a campaign can have. The ones without an ad account here are looked after by hand. */
    public const CONNECTIONS = self::CHANNELS + [
        'whatsapp' => 'whatsapp', 'email' => 'email', 'tiktok' => 'tiktok', 'youtube' => 'youtube', 'linkedin' => 'linkedin', 'x' => 'x', 'snapchat' => 'snapchat', 'pinterest' => 'pinterest',
    ];

    public const NAMES = [
        'facebook' => 'Facebook', 'instagram' => 'Instagram', 'google' => 'Google Ads', 'whatsapp' => 'WhatsApp', 'email' => 'Email', 'tiktok' => 'TikTok',
        'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'x' => 'X (Twitter)', 'snapchat' => 'Snapchat', 'pinterest' => 'Pinterest',
    ];

    /** Nobody pays an ad platform for these. */
    public const FREE = ['whatsapp', 'email'];

    /** @var array<string, class-string<AdPlatform>> */
    private const LIVE = ['meta_ads' => MetaAds::class, 'google_ads' => GoogleAds::class];

    /** Stands in for the number of the ad account while an agency practises. */
    private const PRACTICE = 'practice';

    /** Where a person looks at the ads themselves. */
    public const MANAGERS = ['meta_ads' => 'Ads Manager', 'google_ads' => 'Google Ads'];

    /** The real one, for checking new keys before they are switched on. */
    public function live(string $provider): ?AdPlatform
    {
        return isset(self::LIVE[$provider]) ? app(self::LIVE[$provider]) : null;
    }

    public function driver(Integration $account): AdPlatform
    {
        return $account->isSandbox() ? app(SandboxAds::class) : $this->live($account->provider);
    }

    /** An account that can be used now, or null. */
    public function account(string $provider): ?Integration
    {
        return $this->accounts()->get($provider);
    }

    /** @return Collection<string, Integration> by provider */
    public function accounts(): Collection
    {
        return $this->connected()->filter(fn (Integration $account) => $account->isUsable());
    }

    /** Also the ones whose keys have stopped working. Their ads may still run, so nobody may think they are off. */
    public function connected(): Collection
    {
        // A plain collection: only() on a collection of models looks for ids.
        return agency()->allows('ads.automation') ? Integration::query()->whereIn('provider', array_keys(self::LIVE))->where('status', '<>', 'disconnected')->get()->keyBy('provider')->toBase() : collect();
    }

    public static function idOf(Integration $account): string
    {
        return $account->isSandbox() ? self::PRACTICE : (string) ($account->credential('ad_account_id') ?? $account->credential('customer_id'));
    }
}
