<?php

namespace App\Jobs;

use App\Models\Message;
use App\Services\Messaging\IncomingFiles;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/**
 * Brings the files of an incoming message into our own storage.
 */
#[Tries(5)]
#[Backoff(10, 60, 300, 1800)]
#[Timeout(300)]
class FetchFiles implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly int $messageId)
    {
        $this->onQueue('messages');
    }

    public function handle(IncomingFiles $files): void
    {
        $message = Message::query()->with('conversation')->find($this->messageId);
        $message && $files->collect($message, isLastTry: $this->attempts() >= 5);
    }
}
