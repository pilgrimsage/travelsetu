<?php

namespace Tests\Support;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Stands in for Google Ads and its Data Manager. It answers in the shapes of
 * Google's documentation, and everything that was sent can be read back.
 */
class FakeGoogle
{
    public array $account = ['descriptiveName' => 'Bhutan Desk', 'currencyCode' => 'INR', 'timeZone' => 'Asia/Kolkata', 'status' => 'ENABLED'];

    /** @var array<string, array<string, mixed>> as a search for campaigns shows them, by id */
    public array $campaigns = [];

    /** @var array<int, array<string, mixed>> one row for each campaign and day */
    public array $days = [];

    /** @var array<int, array<string, mixed>> filled in forms */
    public array $leads = [];

    /** @var array<int, array{0: string, 1: string}> campaign id and the rule it broke */
    public array $refusals = [];

    /** @var array<string, array{0: int, 1: string}> an HTTP status and text, by a part of the path or of what is sent */
    public array $refuses = [];

    /** A part of a path. Google does the work, and its next answer gets lost on the way. */
    public ?string $loses = null;

    public array $places = ['Kolkata' => ['1007828', 'IN'], 'Goa' => ['20462', 'IN'], 'Thimphu' => ['1001234', 'BT'], 'India' => ['2356', 'IN']];

    public string $listState = 'SUCCESS';

    public int $listSize = 500;

    /** @var array<int, array{method: string, path: string, data: array, headers: array}> */
    public array $calls = [];

    private static ?array $key = null;

    private int $made = 100;

    /** The budget that was made just before a campaign. */
    private array $waiting = [];

    public static function start(): self
    {
        $google = new self;
        Http::fake([
            'oauth2.googleapis.com/*' => fn (Request $request) => $google->token($request),
            'googleads.googleapis.com/*' => fn (Request $request) => $google->answer($request, 'ads'),
            'datamanager.googleapis.com/*' => fn (Request $request) => $google->answer($request, 'data'),
        ]);

        return $google;
    }

    /** The key file of a service account, as Google Cloud gives it to the agency. */
    public static function keyFile(): string
    {
        return json_encode(['type' => 'service_account', 'project_id' => 'bhutan-desk', 'private_key_id' => '1', 'private_key' => self::key()[0], 'client_email' => 'travelsetu@bhutan-desk.iam.gserviceaccount.com']);
    }

    public static function publicKey(): string
    {
        return self::key()[1];
    }

    /** @return array<int, array<string, mixed>> what was posted to paths that end like this */
    public function sent(string $path): array
    {
        return array_values(array_map(fn (array $call) => $call['data'], array_filter($this->calls, fn (array $call) => $call['method'] === 'POST' && str_ends_with($call['path'], $path))));
    }

    /** @return array<int, array<string, mixed>> what a mutate call makes of one kind, such as "campaignCriterion" */
    public function made(string $kind, int $call = 0): array
    {
        return array_values(array_filter(array_map(fn (array $operation) => $operation["{$kind}Operation"]['create'] ?? null, $this->sent('googleAds:mutate')[$call]['mutateOperations'] ?? [])));
    }

    public function forget(): void
    {
        $this->calls = [];
    }

    public function campaign(string $id, string $name, string $status = 'ELIGIBLE', array $reasons = [], array $budget = [], array $more = []): void
    {
        $this->campaigns[$id] = [
            'campaign' => $more + ['resourceName' => "customers/1234567890/campaigns/{$id}", 'id' => $id, 'name' => $name, 'primaryStatus' => $status, 'primaryStatusReasons' => $reasons, 'startDateTime' => '2027-01-15 00:00:00', 'endDateTime' => '2037-12-30 23:59:59'],
            'campaignBudget' => $budget + ['resourceName' => "customers/1234567890/campaignBudgets/9{$id}", 'amountMicros' => '1000000000', 'explicitlyShared' => false],
        ];
    }

    public function day(string $campaign, string $date, float $spend, float $leads = 0): void
    {
        $this->days[] = ['campaign' => ['id' => $campaign], 'segments' => ['date' => $date], 'metrics' => ['costMicros' => (string) (int) ($spend * 1_000_000), 'impressions' => '1000', 'clicks' => '40', 'conversions' => $leads]];
    }

    private static function key(): array
    {
        if (self::$key === null) {
            $pair = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($pair, $private);
            self::$key = [$private, openssl_pkey_get_details($pair)['key']];
        }

        return self::$key;
    }

    private function token(Request $request)
    {
        $this->calls[] = ['method' => 'POST', 'path' => 'token', 'data' => $request->data(), 'headers' => []];
        [$head, $body, $signature] = explode('.', $request->data()['assertion']);
        $isGood = openssl_verify("{$head}.{$body}", base64_decode(strtr($signature, '-_', '+/')), self::publicKey(), OPENSSL_ALGO_SHA256) === 1;

        return $isGood ? Http::response(['access_token' => 'google-token', 'expires_in' => 3599, 'token_type' => 'Bearer']) : Http::response(['error' => 'invalid_grant', 'error_description' => 'Invalid JWT Signature.'], 400);
    }

    private function answer(Request $request, string $api)
    {
        $version = $api === 'ads' ? config('travelsetu.google.ads_version') : 'v1';
        $path = Str::after((string) parse_url($request->url(), PHP_URL_PATH), "/{$version}/");
        $data = $request->data();
        $this->calls[] = ['method' => $request->method(), 'path' => $path, 'data' => $data, 'headers' => array_map(fn (array $values) => $values[0], $request->headers())];
        if (($request->header('Authorization')[0] ?? '') !== 'Bearer google-token') {
            return Http::response(['error' => ['code' => 401, 'message' => 'Request had invalid authentication credentials.', 'status' => 'UNAUTHENTICATED']], 401);
        }
        foreach ($this->refuses as $part => [$status, $text]) {
            if (str_contains($path.' '.json_encode($data, JSON_UNESCAPED_SLASHES), $part)) {
                return Http::response(['error' => ['code' => $status, 'message' => 'Request contains an invalid argument.', 'details' => [['@type' => 'type.googleapis.com/google.ads.googleads.v26.errors.GoogleAdsFailure', 'errors' => [['message' => $text]]]]]], $status);
            }
        }

        $answer = $api === 'ads' ? $this->ads($path, $data) : $this->data($request->method(), $path, $data);
        if ($this->loses !== null && str_contains($path, $this->loses)) {
            $this->loses = null;

            return Http::failedConnection()($request);
        }

        return Http::response($answer);
    }

    private function ads(string $path, array $data): array
    {
        $end = Str::after($path, 'customers/1234567890/');

        return match (true) {
            $end === 'googleAds:search' => ['results' => $this->search($data['query'])],
            $end === 'googleAds:mutate' => ['mutateOperationResponses' => array_map($this->create(...), $data['mutateOperations'])],
            $end === 'campaigns:mutate' => ['results' => array_map(fn (array $operation) => $this->update($operation['update']), $data['operations'])],
            $end === 'campaignBudgets:mutate' => ['results' => array_map(fn (array $operation) => $this->budget($operation['update']), $data['operations'])],
            $path === 'geoTargetConstants:suggest' => ['geoTargetConstantSuggestions' => $this->suggest($data)],
            default => [],
        };
    }

    private function search(string $query): array
    {
        return match (true) {
            str_contains($query, 'FROM customer ') => [['customer' => $this->account]],
            str_contains($query, 'FROM language_constant') => [['languageConstant' => ['resourceName' => 'languageConstants/1000', 'name' => 'English']], ['languageConstant' => ['resourceName' => 'languageConstants/1056', 'name' => 'Bengali']]],
            str_contains($query, 'FROM ad_group_ad') => array_map(fn (array $row) => ['campaign' => ['id' => $row[0]], 'adGroupAd' => ['policySummary' => ['policyTopicEntries' => [['topic' => $row[1]]]]]], $this->refusals),
            str_contains($query, 'FROM lead_form_submission_data') => array_map(fn (array $lead) => ['leadFormSubmissionData' => $lead], $this->leads),
            str_contains($query, 'segments.date BETWEEN') => array_values(array_filter($this->days, fn (array $day) => preg_match("/BETWEEN '(.+?)' AND '(.+?)'/", $query, $m) && $day['segments']['date'] >= $m[1] && $day['segments']['date'] <= $m[2])),
            default => array_values($this->campaigns),
        };
    }

    private function create(array $operation): array
    {
        $kind = Str::before(array_key_first($operation), 'Operation');
        $id = (string) ++$this->made;
        $new = reset($operation)['create'];
        if ($kind === 'campaign') {
            $this->campaign($id, $new['name'], 'PAUSED', budget: ['resourceName' => 'customers/1234567890/campaignBudgets/'.($this->made - 1)] + $this->waiting, more: Arr::only($new, ['startDateTime', 'endDateTime']));
        }
        $this->waiting = $kind === 'campaignBudget' ? Arr::only($new, ['amountMicros', 'totalAmountMicros']) + ['amountMicros' => null] : $this->waiting;

        return ["{$kind}Result" => ['resourceName' => "customers/1234567890/{$kind}s/{$id}"]];
    }

    private function update(array $values): array
    {
        $id = Str::afterLast($values['resourceName'], '/');
        if (isset($values['status'])) {
            $this->campaigns[$id]['campaign']['primaryStatus'] = $values['status'] === 'PAUSED' ? 'PAUSED' : 'ELIGIBLE';
        }
        $this->campaigns[$id]['campaign'] = Arr::only($values, 'endDateTime') + $this->campaigns[$id]['campaign'];

        return ['resourceName' => $values['resourceName']];
    }

    private function budget(array $values): array
    {
        foreach ($this->campaigns as $id => $row) {
            if ($row['campaignBudget']['resourceName'] === $values['resourceName']) {
                $this->campaigns[$id]['campaignBudget'] = $values + $row['campaignBudget'];
            }
        }

        return ['resourceName' => $values['resourceName']];
    }

    private function suggest(array $data): array
    {
        $rows = [];
        foreach ($data['locationNames']['names'] as $name) {
            [$id, $country] = $this->places[$name] ?? [null, null];
            if ($id && ($data['countryCode'] ?? $country) === $country) {
                // A small place of the same name comes first, as it can at Google.
                $rows[] = ['searchTerm' => $name, 'reach' => '900', 'geoTargetConstant' => ['resourceName' => 'geoTargetConstants/1', 'name' => $name]];
                $rows[] = ['searchTerm' => $name, 'reach' => '9000000', 'geoTargetConstant' => ['resourceName' => "geoTargetConstants/{$id}", 'name' => $name]];
            }
        }

        return $rows;
    }

    private function data(string $method, string $path, array $data): array
    {
        return match (true) {
            str_ends_with($path, '/userLists') => ['name' => $path.'/'.++$this->made, 'id' => (string) $this->made],
            str_contains($path, '/userLists/') => ['id' => Str::afterLast($path, '/'), 'sizeInfo' => ['searchNetworkMembersCount' => (string) $this->listSize]],
            $path === 'requestStatus:retrieve' => ['requestStatusPerDestination' => [['requestStatus' => $this->listState, 'errorInfo' => ['errorCounts' => [['reason' => 'PROCESSING_ERROR_REASON_INTERNAL_ERROR', 'recordCount' => '1']]]]]],
            default => ['requestId' => 'request-'.++$this->made],
        };
    }
}
