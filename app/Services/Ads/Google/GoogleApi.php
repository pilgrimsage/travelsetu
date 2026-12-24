<?php

namespace App\Services\Ads\Google;

use App\Models\Integration;
use App\Services\Ads\AdFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Talks to Google with the agency's own service account. Since September 2026
 * that is all Google asks for: there is no developer token any more.
 *
 * Docs: https://developers.google.com/google-ads/api/docs/oauth/service-accounts
 */
class GoogleApi
{
    /** The Ads API runs campaigns. The Data Manager API takes customer lists and bookings. */
    private const SCOPES = 'https://www.googleapis.com/auth/adwords https://www.googleapis.com/auth/datamanager';

    /** Always this address. The key file names one too, but a file can be made up. */
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    /** Can this text be the key file of a service account? */
    public static function isKeyFile(string $text): bool
    {
        $key = json_decode($text, true);

        return is_array($key) && ($key['type'] ?? null) === 'service_account' && filled($key['client_email'] ?? null) && str_contains((string) ($key['private_key'] ?? ''), 'PRIVATE KEY');
    }

    public static function customer(Integration $account): string
    {
        return 'customers/'.$account->credential('customer_id');
    }

    /** @return array<int, array<string, mixed>> every row, page after page */
    public function search(Integration $account, string $query): array
    {
        $rows = [];
        $page = null;
        do {
            $answer = $this->ads($account, self::customer($account).'/googleAds:search', array_filter(['query' => $query, 'pageToken' => $page]));
            $rows = [...$rows, ...($answer['results'] ?? [])];
            $page = $answer['nextPageToken'] ?? null;
        } while (filled($page));

        return $rows;
    }

    /** One call to the Google Ads API. Docs: https://developers.google.com/google-ads/api/rest/examples */
    public function ads(Integration $account, string $path, array $data): array
    {
        $manager = $account->credential('manager_id');

        return $this->call('post', 'https://googleads.googleapis.com/'.config('travelsetu.google.ads_version')."/{$path}", $account, $data, $manager ? ['login-customer-id' => $manager] : []);
    }

    /** One call to the Data Manager API. Docs: https://developers.google.com/data-manager/api/devguides/quickstart/set-up-access */
    public function data(string $method, Integration $account, string $path, array $data = []): array
    {
        $manager = $account->credential('manager_id');

        return $this->call($method, "https://datamanager.googleapis.com/v1/{$path}", $account, $data, $manager ? ['login-account' => "accountTypes/GOOGLE_ADS/accounts/{$manager}"] : []);
    }

    private function call(string $method, string $url, Integration $account, array $data, array $headers): array
    {
        try {
            $response = Http::withToken($this->token($account))->withHeaders($headers)->acceptJson()->asJson()->timeout(60)->{$method}($url, $data);
        } catch (ConnectionException) {
            throw new AdFailed('Google could not be reached.', canRetry: true);
        }
        if ($response->failed()) {
            throw new AdFailed('Google said: '.$this->problem($response), canRetry: $response->serverError() || $response->status() === 429);
        }

        return (array) $response->json();
    }

    /** The first detail says more than the message, which is mostly "invalid argument". */
    private function problem(Response $response): string
    {
        foreach ((array) $response->json('error.details') as $detail) {
            if (isset($detail['errors'][0]['message'])) {
                return $detail['errors'][0]['message'];
            }
            if (isset($detail['fieldViolations'][0]['description'])) {
                return $detail['fieldViolations'][0]['description'];
            }
        }

        return $response->json('error.message') ?? "error {$response->status()}";
    }

    /**
     * A token lasts an hour. It is made from the key file, without a library.
     *
     * Docs: https://developers.google.com/identity/protocols/oauth2/service-account
     */
    private function token(Integration $account): string
    {
        $file = (string) $account->credential('service_account');
        $name = 'google-token:'.hash('sha256', $file);
        if ($saved = Cache::get($name)) {
            return decrypt($saved);
        }

        $key = json_decode($file, true);
        $code = fn (array $part) => $this->base64(json_encode($part, JSON_UNESCAPED_SLASHES));
        $now = now()->getTimestamp();
        $text = $code(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$code(['iss' => $key['client_email'] ?? '', 'scope' => self::SCOPES, 'aud' => self::TOKEN_URL, 'iat' => $now, 'exp' => $now + 3600]);
        if (! @openssl_sign($text, $signature, (string) ($key['private_key'] ?? ''), OPENSSL_ALGO_SHA256)) {
            throw new AdFailed('This service account key is not complete. Download a new one from Google Cloud and paste the whole file.');
        }
        try {
            $response = Http::asForm()->acceptJson()->timeout(20)->post(self::TOKEN_URL, ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $text.'.'.$this->base64($signature)]);
        } catch (ConnectionException) {
            throw new AdFailed('Google could not be reached.', canRetry: true);
        }
        $token = $response->json('access_token');
        if ($response->failed() || blank($token)) {
            throw new AdFailed('Google did not accept this service account key: '.($response->json('error_description') ?? "error {$response->status()}"), canRetry: $response->serverError());
        }
        Cache::put($name, encrypt($token), now()->addMinutes(50));

        return $token;
    }

    private function base64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
