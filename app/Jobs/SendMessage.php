<?php

namespace App\Jobs;

use App\Exceptions\UserFacing;
use App\Models\Message;
use App\Services\Ai\AiRunner;
use App\Services\Messaging\ChannelManager;
use App\Services\Messaging\SendFailed;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Str;
use Throwable;

/**
 * Hands one stored message to its channel.
 */
#[Tries(self::MAX_TRIES)]
#[Backoff(10, 60, 300)]
#[Timeout(60)]
class SendMessage implements ShouldQueue
{
    use Queueable;

    private const MAX_TRIES = 4;

    public function __construct(public readonly int $messageId)
    {
        $this->onQueue('messages');
    }

    public function handle(ChannelManager $channels, AiRunner $costs): void
    {
        $message = Message::query()->with('conversation.lead')->find($this->messageId);

        // Already handled, or deleted while it waited.
        if ($message === null || $message->status !== 'queued') {
            return;
        }

        try {
            [$gateway, $integration] = $channels->for($message->conversation->channel);
            if (isset($message->meta['testing']) && $message->meta['testing'] !== $integration->isSandbox()) {
                $this->markFailed($message, 'Connection mode changed. Review this message before sending it again.');

                return;
            }
            $id = $gateway->send($message->conversation, $message, $integration);
        } catch (SendFailed $e) {
            if ($e->canRetry && $this->attempts() < self::MAX_TRIES) {
                throw $e;
            }
            $this->markFailed($message, $e->getMessage());

            return;
        } catch (UserFacing $e) {
            $this->markFailed($message, $e->getMessage());

            return;
        }

        $message->update(['status' => 'sent', 'sent_at' => now(), 'provider' => $integration->isSandbox() ? 'sandbox' : $integration->provider, 'provider_message_id' => $id, 'meta' => array_diff_key($message->meta, ['secret' => 1])]);

        // Meta charges for every template, so it counts as spend.
        if (isset($message->meta['template']) && ! $integration->isSandbox() && ($service = $costs->service('whatsapp'))) {
            $costs->record($service, 'template', 1, lead: $message->conversation->lead, isPaid: true);
        }
    }

    public function failed(?Throwable $e): void
    {
        $message = Message::query()->find($this->messageId);
        if ($message?->status === 'queued') {
            $this->markFailed($message, $e?->getMessage() ?? 'The message could not be sent.');
        }
    }

    private function markFailed(Message $message, string $why): void
    {
        $message->update(['status' => 'failed', 'error' => Str::limit($why, 480)]);
    }
}
