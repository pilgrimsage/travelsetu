<?php

namespace App\Jobs;

use App\Services\Ads\AdLeads;
use App\Services\Webhooks\MetaEvents;
use App\Services\Webhooks\WebhookLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/**
 * Handles one incoming WhatsApp, Messenger or Instagram event, or one lead
 * from an ad form, after the webhook has answered 200.
 */
#[Tries(5)]
#[Backoff(5, 30, 120, 600)]
#[Timeout(60)]
class HandleMetaEvent implements ShouldQueue
{
    use Queueable;

    /** @param array<string, mixed> $event */
    public function __construct(private readonly string $provider, private readonly string $eventId, private readonly array $event)
    {
        $this->onQueue('messages');
    }

    public function handle(MetaEvents $events, AdLeads $leads, WebhookLog $log): void
    {
        $log->once($this->provider, $this->eventId, $this->provider === 'meta_ads' ? 'lead' : 'messages', $this->event, function () use ($events, $leads) {
            match ($this->provider) {
                'whatsapp' => $events->whatsapp($this->event),
                'meta_ads' => $leads->fetch((string) $this->event['leadgen_id']),
                default => $events->page($this->provider, $this->event),
            };
        });
    }
}
