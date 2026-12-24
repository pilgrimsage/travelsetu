<?php

namespace App\Services\Messaging\Gateways;

use App\Services\Messaging\SendFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use Throwable;

/**
 * Files on Meta's servers. An agency signs its own events, so a link in one is
 * only followed when it leads to Meta, and never to a server in our network.
 */
trait DownloadsFromMeta
{
    private const META_HOSTS = ['.fbcdn.net', '.fbsbx.com', '.cdninstagram.com', '.facebook.com', '.instagram.com', '.whatsapp.net'];

    private const LARGEST_FILE = 25 * 1024 * 1024;

    private function download(string $url, string $target, ?string $token = null): void
    {
        $this->mustBeMeta($url);
        $options = [
            'allow_redirects' => ['max' => 3, 'protocols' => ['https'], 'on_redirect' => fn (RequestInterface $request, ResponseInterface $response, UriInterface $uri) => $this->mustBeMeta((string) $uri)],
            'progress' => fn (int $total, int $loaded) => max($total, $loaded) > self::LARGEST_FILE ? throw new SendFailed('The file is larger than 25 MB.') : null,
        ];

        try {
            $request = Http::withOptions($options)->timeout(90)->sink($target);
            ($token === null ? $request : $request->withToken($token))->get($url)->throw();
        } catch (ConnectionException $e) {
            throw $this->ourReason($e) ?? new SendFailed('The file could not be reached.', canRetry: true);
        } catch (RequestException $e) {
            throw new SendFailed("The file could not be loaded (error {$e->response->status()}).", canRetry: $e->response->serverError() || $e->response->status() === 404);
        }
    }

    /** Our own "too large" and "not Meta" come back wrapped in an error of the HTTP client. */
    private function ourReason(?Throwable $e): ?SendFailed
    {
        return $e === null || $e instanceof SendFailed ? $e : $this->ourReason($e->getPrevious());
    }

    private function mustBeMeta(string $url): void
    {
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ! Str::endsWith('.'.parse_url($url, PHP_URL_HOST), self::META_HOSTS)) {
            throw new SendFailed('The file is not on a server of Meta.');
        }
    }
}
