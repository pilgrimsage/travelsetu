<?php

namespace App\Services\Messaging\Gateways;

use App\Models\Conversation;
use App\Models\Integration;
use App\Models\Message;
use App\Services\Connections\PageNews;
use App\Services\Messaging\ChannelGateway;
use App\Services\Messaging\FetchesFiles;
use App\Services\Messaging\SendFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Facebook Messenger and Instagram messages. Both use the Send API with the
 * Page access token. The Instagram account must be linked to that Page.
 *
 * Docs: https://developers.facebook.com/documentation/business-messaging/messenger-platform/send-messages
 */
class MetaPageGateway implements ChannelGateway, FetchesFiles
{
    use DownloadsFromMeta;

    public function send(Conversation $conversation, Message $message, Integration $integration): string
    {
        $payload = [
            'recipient' => ['id' => $conversation->external_id],
            'message' => ['text' => $this->text($message)],
        ];
        if ($integration->provider === 'facebook') {
            $payload['messaging_type'] = 'RESPONSE';
        }

        return (string) ($this->call('post', $integration, 'me/messages', $payload)['message_id'] ?? '');
    }

    public function check(Integration $integration): void
    {
        $this->call('get', $integration, 'me', ['fields' => 'id,name']);
    }

    /** The Page has to pass its events on to the app. */
    public function listen(Integration $integration): void
    {
        $this->call('post', $integration, 'me/subscribed_apps', ['subscribed_fields' => PageNews::fieldsFor($integration)]);
    }

    public function fetch(array $source, Integration $integration, string $target): void
    {
        $this->download((string) ($source['url'] ?? ''), $target);
    }

    /** These channels carry links instead of files. */
    private function text(Message $message): string
    {
        $links = array_column($message->attachmentLinks(), 'url');

        return trim($message->outgoingText()."\n".implode("\n", $links));
    }

    private function call(string $method, Integration $integration, string $path, array $data): array
    {
        try {
            $response = Http::baseUrl('https://graph.facebook.com/'.config('travelsetu.meta.graph_version').'/')
                ->withToken((string) $integration->credential('access_token'))
                ->acceptJson()->asJson()->timeout(20)->{$method}($path, $data);
        } catch (ConnectionException) {
            throw new SendFailed('Facebook could not be reached.', canRetry: true);
        }

        if ($response->failed()) {
            throw new SendFailed('Facebook said: '.($response->json('error.message') ?? "error {$response->status()}"), canRetry: $response->serverError() || $response->status() === 429);
        }

        return (array) $response->json();
    }
}
