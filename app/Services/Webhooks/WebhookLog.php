<?php

namespace App\Services\Webhooks;

use App\Models\WebhookEvent;
use Closure;
use Illuminate\Support\Str;
use Throwable;

/**
 * Handles each outside event once. Services repeat events until they get a
 * 200, and sometimes even after that.
 */
class WebhookLog
{
    /** Returns false when this event was already handled. */
    public function once(string $provider, string $eventId, ?string $type, array $payload, Closure $work): bool
    {
        $eventId = Str::limit($eventId, 190, '');
        $event = WebhookEvent::query()->firstOrCreate(['provider' => $provider, 'event_id' => $eventId], ['event_type' => $type, 'payload' => $payload]);
        if ($event->status === 'processed' || $event->status === 'ignored') {
            return false;
        }

        try {
            $handled = $work();
            $event->update(['status' => $handled === false ? 'ignored' : 'processed', 'processed_at' => now(), 'error' => null]);
        } catch (Throwable $e) {
            $event->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 480)]);
            // The service gets an error and sends the event again.
            throw $e;
        }

        return true;
    }
}
