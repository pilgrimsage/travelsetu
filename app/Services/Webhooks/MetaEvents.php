<?php

namespace App\Services\Webhooks;

use App\Enums\Channel;
use App\Models\Message;
use App\Services\Ads\AdLeads;
use App\Services\AfterSales\WordingApproval;
use App\Services\Messaging\Inbound;
use App\Services\Messaging\IncomingFiles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Turns WhatsApp, Messenger and Instagram events into messages in the inbox.
 * Runs for one agency at a time, see HandleMetaEvent.
 */
class MetaEvents
{
    public function __construct(private readonly Inbound $inbound, private readonly WordingApproval $approval, private readonly AdLeads $ads) {}

    /** One "value" block of a WhatsApp change: messages, or the answer on a template. */
    public function whatsapp(array $value): void
    {
        if (isset($value['message_template_id'])) {
            $this->approval->answered($value);

            return;
        }
        $names = collect($value['contacts'] ?? [])->mapWithKeys(fn (array $c) => [$c['wa_id'] ?? '' => $c['profile']['name'] ?? null]);

        foreach ($value['messages'] ?? [] as $message) {
            $from = (string) $message['from'];
            $referral = $message['referral'] ?? null;
            $this->inbound->receive(Channel::WhatsApp, $from, $names[$from] ?? null, $this->whatsappText($message), [
                'provider' => 'whatsapp', 'provider_message_id' => $message['id'], 'attachments' => $this->whatsappFiles($message), 'answer' => $message['type'] !== 'reaction',
                // A link in a post opens a chat with a referral too. Only an ad has an id we know.
                'lead' => $referral ? $this->ads->fromChat(($referral['source_type'] ?? 'ad') === 'ad' ? $referral['source_id'] ?? null : null, $referral['headline'] ?? null) : [],
            ]);
        }
        foreach ($value['statuses'] ?? [] as $status) {
            $this->status('whatsapp', $status['id'], $status['status'], $status['timestamp'] ?? null, $status['errors'][0]['title'] ?? null);
        }
    }

    /** One item of the "messaging" list of a Messenger or Instagram event. */
    public function page(string $provider, array $event): void
    {
        $message = $event['message'] ?? null;
        if ($message !== null && empty($message['is_echo'])) {
            [$text, $files] = $this->pageParts($message);
            $this->inbound->receive(Channel::from($provider), (string) $event['sender']['id'], null, $text, [
                'provider' => $provider, 'provider_message_id' => $message['mid'], 'attachments' => $files, 'lead' => $this->fromAd($event),
            ]);
        }
        $message === null && $this->fromAd($event);
        foreach ($event['delivery']['mids'] ?? [] as $id) {
            $this->status($provider, $id, 'delivered', null, null);
        }
    }

    /**
     * The ad behind a chat. Meta puts it in the first message, or sends it a
     * moment before in an event of its own.
     *
     * Docs: https://developers.facebook.com/documentation/business-messaging/messenger-platform/webhooks/webhook-events/messaging_referrals
     */
    private function fromAd(array $event): array
    {
        $key = 'ad-chat:'.agency()->id.':'.($event['sender']['id'] ?? '');
        $referral = $event['message']['referral'] ?? $event['referral'] ?? $event['postback']['referral'] ?? null;
        if (! isset($event['message'])) {
            ($referral['source'] ?? null) === 'ADS' && Cache::put($key, $referral, now()->addDay());

            return [];
        }
        $referral ??= Cache::pull($key);
        if (($referral['source'] ?? null) !== 'ADS') {
            return [];
        }

        return $this->ads->fromChat($referral['ad_id'] ?? null, $referral['ads_context_data']['ad_title'] ?? null);
    }

    private function status(string $provider, string $id, string $status, ?string $timestamp, ?string $error): void
    {
        $message = Message::query()->where('provider', $provider)->where('provider_message_id', $id)->first();
        if ($message === null) {
            return;
        }
        $at = $timestamp ? Carbon::createFromTimestampUTC((int) $timestamp) : now();
        $rank = ['queued' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];

        // Events can arrive in the wrong order, so a message never goes backwards.
        if ($status === 'failed') {
            $message->update(['status' => 'failed', 'error' => $error ?? 'The message was not delivered.']);
        } elseif (isset($rank[$status]) && $rank[$status] > ($rank[$message->status] ?? 9)) {
            $message->update(['status' => $status] + ($status === 'delivered' ? ['delivered_at' => $at] : []) + ($status === 'read' ? ['read_at' => $at, 'delivered_at' => $message->delivered_at ?? $at] : []));
        }
    }

    private function whatsappText(array $message): ?string
    {
        return match ($message['type']) {
            'text' => $message['text']['body'],
            'button' => $message['button']['text'],
            'interactive' => $message['interactive']['button_reply']['title'] ?? $message['interactive']['list_reply']['title'] ?? '[Pressed a button]',
            'image', 'video', 'document' => $message[$message['type']]['caption'] ?? null,
            'audio', 'sticker' => null,
            'location' => sprintf('[Location] https://maps.google.com/?q=%F,%F', $message['location']['latitude'], $message['location']['longitude']),
            'reaction' => isset($message['reaction']['emoji']) ? "Reacted with {$message['reaction']['emoji']}" : 'Took back a reaction',
            'contacts' => implode("\n", array_map(fn (array $c) => trim('[Contact] '.($c['name']['formatted_name'] ?? '').' '.($c['phones'][0]['phone'] ?? '')), $message['contacts'] ?? [])),
            default => '[WhatsApp could not pass this message on. Ask them to send it another way.]',
        };
    }

    private function whatsappFiles(array $message): array
    {
        $kind = $message['type'];
        $file = in_array($kind, ['image', 'video', 'audio', 'document', 'sticker'], true) ? $message[$kind] ?? null : null;

        return isset($file['id']) ? [IncomingFiles::waiting($kind, ['id' => (string) $file['id']], $file['filename'] ?? null, $file['mime_type'] ?? null)] : [];
    }

    /**
     * Shared posts, reels and stories come as an attachment too. Those stay links.
     *
     * @return array{0: ?string, 1: array<int, array<string, mixed>>}
     */
    private function pageParts(array $message): array
    {
        $files = $lines = [];
        foreach ($message['attachments'] ?? [] as $item) {
            $url = $item['payload']['url'] ?? null;
            if ($url !== null && in_array($item['type'], ['image', 'video', 'audio', 'file'], true)) {
                $files[] = IncomingFiles::waiting($item['type'], ['url' => $url]);
            } else {
                $lines[] = trim('[Shared '.str_replace('_', ' ', (string) $item['type'])."] {$url}");
            }
        }

        return [implode("\n", array_filter([$message['text'] ?? null, ...$lines])) ?: null, $files];
    }
}
