<?php

namespace App\Services\Ads\Meta;

use App\Models\Integration;
use App\Services\Ads\AdFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Talks to Meta's Marketing API with the agency's own token.
 *
 * Docs: https://developers.facebook.com/documentation/ads-commerce/marketing-api/get-started/authorization
 */
class MetaGraph
{
    /** Meta's numbers for "too many calls" and "try again later". */
    private const BUSY = [1, 2, 4, 17, 32, 341, 613, 80000, 80003, 80004, 80005, 80014];

    /** A list longer than this is a mistake, not a list. */
    private const MOST_ROWS = 20000;

    /** @var array<string, string> */
    private array $pageTokens = [];

    public static function act(Integration $account): string
    {
        return 'act_'.$account->credential('ad_account_id');
    }

    public function get(Integration $account, string $path, array $data = [], ?string $token = null): array
    {
        return $this->call('get', $account, $path, $data, $token);
    }

    public function post(Integration $account, string $path, array $data = [], ?string $token = null): array
    {
        return $this->call('post', $account, $path, $data, $token);
    }

    /** Every row of a list, page after page. */
    public function all(Integration $account, string $path, array $data, ?string $token = null): array
    {
        $rows = [];
        $after = null;
        do {
            $answer = $this->get($account, $path, $data + ['limit' => 200] + ($after ? ['after' => $after] : []), $token);
            $rows = [...$rows, ...($answer['data'] ?? [])];
            $after = isset($answer['paging']['next']) ? $answer['paging']['cursors']['after'] ?? null : null;
        } while ($after !== null && count($rows) < self::MOST_ROWS);

        return $rows;
    }

    /** Forms and leads belong to the page, and the page has a token of its own. */
    public function pageToken(Integration $account): string
    {
        $page = (string) $account->credential('page_id');

        return $this->pageTokens[$page.$account->credential('access_token')] ??= $this->get($account, $page, ['fields' => 'access_token'])['access_token']
            ?? throw new AdFailed('This token can\'t manage your page. In Meta Business Settings, give the system user your page with full control, then make a new token.');
    }

    private function call(string $method, Integration $account, string $path, array $data, ?string $token): array
    {
        try {
            $response = Http::baseUrl('https://graph.facebook.com/'.config('travelsetu.meta.graph_version').'/')
                ->withToken($token ?? (string) $account->credential('access_token'))->acceptJson()->asJson()->timeout(30)->{$method}($path, $data);
        } catch (ConnectionException) {
            throw new AdFailed('Meta could not be reached.', canRetry: true);
        }
        if ($response->failed()) {
            $error = (array) $response->json('error');
            // Meta has one text for programs, and often a better one for people.
            throw new AdFailed(
                'Meta said: '.($error['error_user_msg'] ?? $error['message'] ?? "error {$response->status()}"),
                canRetry: $response->serverError() || $response->status() === 429 || in_array($error['code'] ?? 0, self::BUSY, true),
            );
        }

        return (array) $response->json();
    }
}
