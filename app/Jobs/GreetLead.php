<?php

namespace App\Jobs;

use App\Models\Lead;
use App\Services\Automation\Automations;
use App\Services\Messaging\Outbox;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/**
 * The first message to someone who filled in a form or came from an ad.
 * Skipped when a person was quicker.
 */
#[Tries(2)]
#[Timeout(60)]
class GreetLead implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $leadId)
    {
        $this->onQueue('messages');
    }

    public function handle(Outbox $outbox, Automations $automations): void
    {
        $lead = Lead::query()->find($this->leadId);
        if ($lead === null || $lead->last_outbound_at !== null || ! $lead->status->isOpen() || ! $lead->allowsAutomation('ad_lead_reply')) {
            return;
        }

        $text = strtr((string) agency()->setting('leads.opening_message'), ['{name}' => $lead->firstName(), '{package}' => $lead->package_name ?? $lead->destination ?? 'your trip']);
        [$message, $reason] = $outbox->reach($lead, $text);

        if ($message === null) {
            $lead->update(['needs_human' => true, 'needs_human_reason' => "The first message could not go out: {$reason}"]);

            return;
        }
        $automations->count('ad_lead_reply');
    }
}
