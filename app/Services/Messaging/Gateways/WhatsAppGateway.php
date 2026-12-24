<?php

namespace App\Services\Messaging\Gateways;

use App\Models\Conversation;
use App\Models\Integration;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Services\Messaging\ChannelGateway;
use App\Services\Messaging\FetchesFiles;
use App\Services\Messaging\SendFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp Business Platform, Cloud API.
 *
 * Docs: https://developers.facebook.com/documentation/business-messaging/whatsapp/messages/send-messages
 */
class WhatsAppGateway implements ChannelGateway, FetchesFiles
{
    use DownloadsFromMeta;

    public function send(Conversation $conversation, Message $message, Integration $integration): string
    {
        $base = ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => '+'.$conversation->external_id];
        // One message carries one file. The inbox sends several files as several messages.
        $file = $message->attachmentLinks()[0] ?? null;

        $body = match (true) {
            isset($message->meta['template']) => $base + ['type' => 'template', 'template' => $message->meta['template']],
            $file !== null && in_array($file['mime'], ['image/jpeg', 'image/png'], true) => $base + ['type' => 'image', 'image' => array_filter([
                'link' => $file['url'], 'caption' => $message->outgoingText(),
            ])],
            $file !== null => $base + ['type' => 'document', 'document' => array_filter([
                'link' => $file['url'], 'filename' => $file['name'], 'caption' => $message->outgoingText(),
            ])],
            default => $base + ['type' => 'text', 'text' => ['preview_url' => true, 'body' => $message->outgoingText()]],
        };

        $response = $this->call(fn () => $this->client($integration)->post($integration->credential('phone_number_id').'/messages', $body));

        return (string) $response->json('messages.0.id');
    }

    public function check(Integration $integration): void
    {
        $this->call(fn () => $this->client($integration)->get((string) $integration->credential('phone_number_id'), ['fields' => 'id,display_phone_number']));
    }

    /** Docs: https://developers.facebook.com/documentation/business-messaging/whatsapp/solution-providers/manage-webhooks/ */
    public function listen(Integration $integration): void
    {
        $this->call(fn () => $this->client($integration)->post($integration->credential('business_account_id').'/subscribed_apps'));
    }

    /**
     * The event holds an id. The link behind it works for five minutes.
     *
     * Docs: https://developers.facebook.com/documentation/business-messaging/whatsapp/business-phone-numbers/media
     */
    public function fetch(array $source, Integration $integration, string $target): void
    {
        $id = preg_replace('/\D/', '', (string) ($source['id'] ?? ''));
        $url = (string) $this->call(fn () => $this->client($integration)->get($id, ['phone_number_id' => $integration->credential('phone_number_id')]))->json('url');
        $this->download($url, $target, $integration->credential('access_token'));
    }

    /** Send a template to Meta for approval and return its id. */
    public function submitTemplate(Integration $integration, MessageTemplate $template): string
    {
        preg_match_all('/\{(\w+)\}/', $template->body, $found);
        $names = array_values(array_unique($found[1]));

        $component = ['type' => 'body', 'text' => preg_replace('/\{(\w+)\}/', '{{$1}}', $template->body)];
        if ($names !== []) {
            $samples = ['name' => 'Asha', 'dest' => 'Bhutan', 'occasion' => 'birthday', 'agency' => agency()->name, 'update' => 'Your balance of ₹40,000 is due on 12 March. You can pay on the link we sent.'];
            $component['example'] = ['body_text_named_params' => array_map(
                fn ($name) => ['param_name' => $name, 'example' => $samples[$name] ?? 'example'], $names,
            )];
        }

        $response = $this->call(fn () => $this->client($integration)->post($integration->credential('business_account_id').'/message_templates', [
            'name' => $template->name,
            'language' => $template->language,
            'category' => $template->category,
            'parameter_format' => 'named',
            'components' => [$component],
        ]));

        return (string) $response->json('id');
    }

    private function client(Integration $integration): PendingRequest
    {
        return Http::baseUrl('https://graph.facebook.com/'.config('travelsetu.meta.graph_version').'/')
            ->withToken((string) $integration->credential('access_token'))
            ->acceptJson()->asJson()->timeout(20);
    }

    private function call(callable $request): Response
    {
        try {
            /** @var Response $response */
            $response = $request();
        } catch (ConnectionException) {
            throw new SendFailed('WhatsApp could not be reached.', canRetry: true);
        }

        if ($response->failed()) {
            throw new SendFailed(
                'WhatsApp said: '.($response->json('error.error_data.details') ?? $response->json('error.message') ?? "error {$response->status()}"),
                canRetry: $response->serverError() || $response->status() === 429,
            );
        }

        return $response;
    }
}
