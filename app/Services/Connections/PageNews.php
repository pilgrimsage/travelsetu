<?php

namespace App\Services\Connections;

use App\Models\Integration;

/**
 * What a Facebook page tells the agency's Meta app about. Meta keeps one list
 * for each page and app, and a new list takes the place of the old one. So
 * Messenger, Instagram and lead forms always ask for what all of them need.
 *
 * Docs: https://developers.facebook.com/documentation/pages-api/webhooks-for-pages
 */
class PageNews
{
    private const FIELDS = [
        'facebook' => ['messages', 'message_deliveries', 'messaging_referrals'],
        // Instagram only sends when its page is subscribed. Any field will do, and this one does not ask for the Messenger permission.
        'instagram' => ['feed'],
        'meta_ads' => ['leadgen'],
    ];

    public static function fieldsFor(Integration $account): string
    {
        return Integration::query()->linked()->whereIn('provider', array_keys(self::FIELDS))->whereKeyNot($account->id)->get()
            ->filter(fn (Integration $other) => $other->credential('app_secret') === $account->credential('app_secret') && self::mayShareAPage($account, $other))
            ->push($account)->flatMap(fn (Integration $one) => self::FIELDS[$one->provider])->unique()->implode(',');
    }

    /** Instagram does not tell us its page, so it counts as the same one. */
    private static function mayShareAPage(Integration $a, Integration $b): bool
    {
        return in_array('instagram', [$a->provider, $b->provider], true) || $a->credential('page_id') === $b->credential('page_id');
    }
}
