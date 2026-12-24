<?php

namespace App\Jobs;

use App\Models\Message;
use App\Services\Ai\InboxAssistant;
use App\Services\Automation\LeadRules;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/**
 * Lets AI read an incoming message and answer it or prepare a draft.
 */
#[Tries(2)]
#[Timeout(120)]
class AnswerMessage implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $messageId)
    {
        $this->onQueue('messages');
    }

    public function handle(InboxAssistant $assistant, LeadRules $rules): void
    {
        $message = Message::query()->with('conversation.lead')->find($this->messageId);
        $lead = $message?->conversation->lead;
        if ($lead === null) {
            return;
        }
        // Someone, or a later message, has already moved the chat on.
        $isOld = $message->conversation->messages()->where('id', '>', $message->id)->where('status', '<>', 'draft')->exists();

        // The agency's own rules come first, because one of them may want a person to answer.
        $rules->look($lead, $message->body);
        if ($isOld) {
            return;
        }
        $assistant->answer($message);
        // By now AI has read the place, the date and the budget, and that can make another rule fit.
        $rules->look($lead, $message->body);
    }
}
