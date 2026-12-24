<?php

namespace App\Services\Ads;

use App\Models\AdAudience;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\PlatformCampaign;
use Carbon\CarbonImmutable;

/**
 * One ad platform. To add another, write a class for this contract and list it
 * in AdPlatforms. Every method throws AdFailed when the platform says no.
 *
 * Amounts are in the home currency of the agency: an ad account that counts in
 * another one can't be connected.
 */
interface AdPlatform
{
    /**
     * Prove that the keys work and may do what we need.
     *
     * @return array{name: string, currency: string, timezone: string}
     */
    public function check(Integration $account): array;

    /** Ask the platform to tell us about new leads, where it has to be asked. */
    public function listen(Integration $account): void;

    /**
     * The campaigns in the account, without the ones that were deleted there.
     * "status" is one of the words in platform_campaigns.
     *
     * @return array<int, array{id: string, name: string, goal: string, status: string, note: ?string, daily: ?float, total: ?float, starts_on: ?string, ends_on: ?string, parts: array<string, mixed>}>
     */
    public function campaigns(Integration $account): array;

    /** @return array<int, array{campaign: string, date: string, spend: float, impressions: int, clicks: int, leads: int}> */
    public function numbers(Integration $account, CarbonImmutable $from, CarbonImmutable $to): array;

    /**
     * Make the campaign there and switch it on. Nothing may show before every
     * part is in place. After a failure it goes on where it stopped.
     */
    public function publish(Integration $account, PlatformCampaign $copy): void;

    public function pause(Integration $account, PlatformCampaign $copy): void;

    public function resume(Integration $account, PlatformCampaign $copy): void;

    /** @param array{daily?: float, total?: float, ends_on?: string} $to */
    public function change(Integration $account, PlatformCampaign $copy, array $to): void;

    /**
     * Send a whole group. People who are not in it any more are taken off.
     *
     * @param  array<int, array<int, string>>  $rows  From Audiences::codes()
     */
    public function sendAudience(Integration $account, AdAudience $audience, array $rows): void;

    /** Some time after sending: do what had to wait, and see if the platform can use the list. */
    public function checkAudience(Integration $account, AdAudience $audience): void;

    /** Can it look for others who are like the people in a group? */
    public function findsAlike(): bool;

    public function makeAlike(Integration $account, AdAudience $alike, AdAudience $like): void;

    /**
     * Leads since then. The platform tells us about each one at once, and this
     * finds those whose message got lost.
     *
     * @return iterable<array{id: string, campaign: ?string, ad: ?string, form: ?string, click: ?string, via: string, at: ?string, is_test: bool, answers: array<string, string>}>
     */
    public function leads(Integration $account, CarbonImmutable $since): iterable;

    /** The campaign an ad belongs to, for people who opened a chat from it. */
    public function campaignOf(Integration $account, string $adId): ?string;

    /**
     * Tell the platform how far a lead from its ad has come ("quoted" or
     * "booked"), so it learns who really books. False when there is nothing to
     * tell it with.
     */
    public function report(Integration $account, Lead $lead, string $step): bool;

    /** Where a person looks at this campaign on the platform. */
    public function link(PlatformCampaign $copy): ?string;
}
