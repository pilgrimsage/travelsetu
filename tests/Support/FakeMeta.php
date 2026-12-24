<?php

namespace Tests\Support;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Stands in for Meta's servers. It keeps what the app makes and answers in the
 * shapes of Meta's documentation. Everything that was sent can be read back.
 */
class FakeMeta
{
    public array $account = ['name' => 'Bhutan Desk', 'currency' => 'INR', 'timezone_name' => 'Asia/Kolkata', 'account_status' => 1];

    /** @var array<int, array<string, mixed>> as the list of campaigns shows them */
    public array $campaigns = [];

    /** @var array<int, array<string, mixed>> */
    public array $ads = [];

    /** @var array<int, array<string, mixed>> one row for each campaign and day */
    public array $days = [];

    /** @var array<string, array<string, mixed>> filled in forms, by lead id */
    public array $leads = [];

    /** @var array<string, array{0: int, 1: string}> an error code and text, by a part of the path */
    public array $refuses = [];

    public array $places = [
        'Kolkata' => ['key' => '1041', 'name' => 'Kolkata', 'type' => 'city', 'country_code' => 'IN'],
        'Goa' => ['key' => '1735', 'name' => 'Goa', 'type' => 'region', 'country_code' => 'IN'],
    ];

    public array $audienceState = ['code' => 200, 'description' => 'This audience is ready for use.'];

    /** @var array<int, array{method: string, path: string, data: array, token: string}> */
    public array $calls = [];

    private int $made = 0;

    public static function start(): self
    {
        $meta = new self;
        Http::fake(['graph.facebook.com/*' => fn (Request $request) => $meta->answer($request)]);

        return $meta;
    }

    /** @return array<int, array<string, mixed>> what was posted to paths that end like this */
    public function sent(string $path): array
    {
        return array_values(array_map(fn (array $call) => $call['data'], array_filter($this->calls, fn (array $call) => $call['method'] === 'POST' && str_ends_with($call['path'], $path))));
    }

    public function forget(): void
    {
        $this->calls = [];
    }

    public function campaign(string $id, string $name, array $more = [], string $ad = 'ACTIVE'): void
    {
        $this->campaigns[] = $more + ['id' => $id, 'name' => $name, 'objective' => 'OUTCOME_LEADS', 'effective_status' => 'ACTIVE', 'daily_budget' => '100000', 'start_time' => '2027-01-15T00:00:00+0530'];
        $this->ads[] = ['id' => "ad-{$id}", 'campaign_id' => $id, 'effective_status' => $ad];
    }

    public function day(string $campaign, string $date, float $spend, int $leads = 0, int $chats = 0): void
    {
        $this->days[] = ['campaign_id' => $campaign, 'date_start' => $date, 'date_stop' => $date, 'spend' => (string) $spend, 'impressions' => '1000', 'clicks' => '40', 'actions' => [
            ['action_type' => 'lead', 'value' => (string) $leads], ['action_type' => 'onsite_conversion.messaging_conversation_started_7d', 'value' => (string) $chats],
        ]];
    }

    /** @param array<string, string> $answers */
    public function lead(string $id, ?string $campaign, array $answers, string $at = '2027-02-10T05:50:00+0000', string $platform = 'fb'): void
    {
        $this->leads[$id] = ['id' => $id, 'created_time' => $at, 'ad_id' => "ad-{$campaign}", 'campaign_id' => $campaign, 'form_id' => '777', 'platform' => $platform,
            'field_data' => collect($answers)->map(fn (string $value, string $name) => ['name' => $name, 'values' => [$value]])->values()->all()];
    }

    private function answer(Request $request)
    {
        $path = Str::after((string) parse_url($request->url(), PHP_URL_PATH), '/'.config('travelsetu.meta.graph_version').'/');
        $data = $request->data();
        $this->calls[] = ['method' => $request->method(), 'path' => $path, 'data' => $data, 'token' => Str::after($request->header('Authorization')[0] ?? '', 'Bearer ')];
        foreach ($this->refuses as $part => [$code, $text]) {
            if (str_contains("{$request->method()} {$path}", $part)) {
                return Http::response(['error' => ['message' => 'Technical text', 'type' => 'OAuthException', 'code' => $code, 'error_user_msg' => $text]], 400);
            }
        }

        return Http::response($request->method() === 'GET' ? $this->get($path, $data) : $this->post($path, $data));
    }

    private function get(string $path, array $data): array
    {
        $end = Str::afterLast($path, '/');

        return match (true) {
            $path === 'search' => ['data' => $this->search($data)],
            $end === 'campaigns' => ['data' => $this->campaigns],
            $end === 'ads' => ['data' => $this->ads],
            $end === 'insights' => ['data' => array_values(array_filter($this->days, fn (array $day) => $day['date_start'] >= json_decode($data['time_range'])->since && $day['date_start'] <= json_decode($data['time_range'])->until))],
            $end === 'leadgen_forms' => ['data' => [['id' => '777', 'leads_count' => count($this->leads)], ['id' => '778', 'leads_count' => 0]]],
            $end === 'leads' => ['data' => array_values(array_filter($this->leads, fn (array $lead) => strtotime($lead['created_time']) > json_decode($data['filtering'])[0]->value))],
            str_starts_with($path, 'act_') => $this->account + ['id' => $path],
            isset($this->leads[$path]) => $this->leads[$path],
            ($data['fields'] ?? '') === 'access_token' => ['access_token' => 'page-token', 'id' => $path],
            ($data['fields'] ?? '') === 'delivery_status' => ['delivery_status' => $this->audienceState, 'id' => $path],
            ($data['fields'] ?? '') === 'campaign_id' => Arr::only(collect($this->ads)->firstWhere('id', $path) ?? [], 'campaign_id'),
            default => ['id' => $path],
        };
    }

    private function post(string $path, array $data): array
    {
        $end = Str::afterLast($path, '/');
        $id = $end.'-'.++$this->made;
        if ($end === 'campaigns') {
            $this->campaigns[] = ['id' => $id, 'name' => $data['name'], 'objective' => $data['objective'], 'effective_status' => 'PAUSED'] + array_map(strval(...), Arr::only($data, ['daily_budget', 'lifetime_budget']));
        } elseif ($end === 'ads') {
            $this->ads[] = ['id' => $id, 'campaign_id' => last($this->campaigns)['id'], 'effective_status' => 'PENDING_REVIEW'];
        } elseif (isset($data['status'])) {
            $this->campaigns = array_map(fn (array $row) => $row['id'] === $path ? ['effective_status' => $data['status']] + $row : $row, $this->campaigns);
        }

        return match (true) {
            $end === 'adimages' => ['images' => ['bytes' => ['hash' => 'photo-hash', 'url' => 'https://example.com/photo.jpg']]],
            in_array($end, ['campaigns', 'adsets', 'ads', 'adcreatives', 'leadgen_forms', 'customaudiences'], true) => ['id' => $id],
            $end === 'usersreplace' => ['audience_id' => $path, 'num_received' => count($data['payload']['data']), 'num_invalid_entries' => 0],
            default => ['success' => true],
        };
    }

    private function search(array $data): array
    {
        return match ($data['type']) {
            'adgeolocation' => isset($this->places[$data['q']]) ? [$this->places[$data['q']]] : [],
            'adinterest' => $data['q'] === 'Trekking' ? [['id' => '6003', 'name' => 'Trekking']] : [],
            'adlocale' => $data['q'] === 'English' ? [['key' => 6, 'name' => 'English (US)'], ['key' => 1001, 'name' => 'English (All)']] : ($data['q'] === 'Bengali' ? [['key' => 45, 'name' => 'Bengali']] : []),
            default => [],
        };
    }
}
