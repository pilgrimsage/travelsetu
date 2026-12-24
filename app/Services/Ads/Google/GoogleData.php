<?php

namespace App\Services\Ads\Google;

use App\Models\AdAudience;
use App\Models\Integration;
use App\Models\Lead;
use App\Services\Ads\AdFailed;
use App\Support\ContactCode;

/**
 * Customer lists and bookings go to Google through its Data Manager API. The
 * Ads API stopped taking lists from new users in April 2026.
 *
 * Docs: https://developers.google.com/data-manager/api/devguides/audiences/google-ads/customer-match/create-audience
 */
class GoogleData
{
    private const PEOPLE_AT_ONCE = 10000;

    /** Google does not show ads to a list with fewer people than this. */
    private const SMALLEST = 100;

    /** We only send people who may be contacted. Europe wants to hear it with every call. */
    private const CONSENT = ['adUserData' => 'CONSENT_GRANTED', 'adPersonalization' => 'CONSENT_GRANTED'];

    public function __construct(private readonly GoogleApi $api) {}

    /**
     * Google can only add people. To replace a list, everyone is sent again,
     * and once that is read, those who were added before this moment go.
     *
     * Docs: https://developers.google.com/data-manager/api/devguides/audiences/google-ads/customer-match/remove-all-members
     */
    public function sendAudience(Integration $account, AdAudience $audience, array $rows): void
    {
        if ($audience->external_id === null) {
            $made = $this->api->data('post', $account, $this->account($account).'/userLists', [
                'displayName' => $audience->title(), 'description' => 'Kept up to date by TravelSetu.', 'membershipDuration' => (540 * 86400).'s',
                'ingestedUserListInfo' => ['uploadKeyTypes' => ['CONTACT_ID'], 'contactIdInfo' => ['dataSourceType' => 'DATA_SOURCE_TYPE_FIRST_PARTY']],
            ]);
            $audience->fill(['external_id' => (string) ($made['id'] ?? throw new AdFailed('Google gave no answer that can be used. Try again.', canRetry: true))])->save();
        }

        $before = now()->toIso8601ZuluString();
        $requests = [];
        foreach (array_chunk($rows, self::PEOPLE_AT_ONCE) as $batch) {
            $requests[] = $this->api->data('post', $account, 'audienceMembers:ingest', [
                'destinations' => [$this->destination($account, $audience->external_id)], 'encoding' => 'HEX', 'consent' => self::CONSENT, 'termsOfService' => ['customerMatchTermsOfServiceStatus' => 'ACCEPTED'],
                'audienceMembers' => array_map(fn (array $row) => ['userData' => ['userIdentifiers' => $this->identifiers($row[0], $row[1])]], $batch),
            ])['requestId'] ?? null;
        }
        $audience->pending = ['requests' => array_values(array_filter($requests)), 'remove_before' => $before];
    }

    public function checkAudience(Integration $account, AdAudience $audience): void
    {
        foreach ($audience->pending['requests'] ?? [] as $request) {
            $answer = $this->api->data('get', $account, 'requestStatus:retrieve', ['requestId' => $request])['requestStatusPerDestination'][0] ?? [];
            $status = $answer['requestStatus'] ?? 'PROCESSING';
            if (in_array($status, ['PROCESSING', 'REQUEST_STATUS_UNKNOWN'], true)) {
                return;
            }
            if ($status === 'FAILED') {
                $audience->fill(['status' => 'failed', 'pending' => null, 'fingerprint' => null, 'note' => 'Google could not read the list: '.str_replace('_', ' ', mb_strtolower($answer['errorInfo']['errorCounts'][0]['reason'] ?? 'no reason given')).'.']);

                return;
            }
        }
        if ($before = $audience->pending['remove_before'] ?? null) {
            $this->api->data('post', $account, 'audienceMembers:removeAll', ['destinations' => [$this->destination($account, $audience->external_id)], 'removeAsOfTime' => $before]);
            $audience->pending = null;
        }

        $size = $this->api->data('get', $account, $this->account($account)."/userLists/{$audience->external_id}")['sizeInfo'] ?? [];
        $found = (int) ($size['searchNetworkMembersCount'] ?? 0);
        $audience->fill($found >= self::SMALLEST ? ['status' => 'ready', 'note' => null] : ['status' => 'small', 'note' => 'Google needs at least 100 people it can find. New lists take up to two days.']);
    }

    /**
     * Counts a booking for the click it came from.
     *
     * Docs: https://developers.google.com/data-manager/api/devguides/events/google-ads/offline/send-events
     */
    public function sendBooking(Integration $account, Lead $lead): bool
    {
        $action = $account->credential('conversion_action');
        $click = $lead->ad_trace['click'] ?? null;
        if (blank($action) || blank($click)) {
            return false;
        }
        $this->api->data('post', $account, 'events:ingest', [
            'destinations' => [$this->destination($account, $action)], 'encoding' => 'HEX', 'consent' => self::CONSENT,
            'events' => [array_filter([
                'adIdentifiers' => ['gclid' => $click], 'eventTimestamp' => ($lead->won_at ?? now())->toIso8601ZuluString(), 'eventSource' => 'WEB', 'transactionId' => $lead->ref,
                'conversionValue' => $lead->booked_amount, 'currency' => $lead->booked_amount ? agency()->currency : null,
                'userData' => ($known = $this->identifiers(ContactCode::email($lead->email, forGoogle: true), ContactCode::phone($lead->phone_norm, forGoogle: true))) ? ['userIdentifiers' => $known] : null,
            ])],
        ]);

        return true;
    }

    /** @return array<int, array<string, string>> */
    private function identifiers(string $email, string $phone): array
    {
        return array_values(array_filter([$email !== '' ? ['emailAddress' => $email] : null, $phone !== '' ? ['phoneNumber' => $phone] : null]));
    }

    private function account(Integration $account): string
    {
        return 'accountTypes/GOOGLE_ADS/accounts/'.$account->credential('customer_id');
    }

    /** Which list or which conversion, in which account. */
    private function destination(Integration $account, string $id): array
    {
        $manager = $account->credential('manager_id');

        return array_filter([
            'operatingAccount' => ['accountType' => 'GOOGLE_ADS', 'accountId' => $account->credential('customer_id')],
            'loginAccount' => $manager ? ['accountType' => 'GOOGLE_ADS', 'accountId' => $manager] : null, 'productDestinationId' => $id,
        ]);
    }
}
