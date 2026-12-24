<?php

namespace App\Jobs;

use App\Models\Integration;
use App\Services\Messaging\Email\MailReader;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/**
 * Looks for new email of one agency. A job of its own, so a slow mail server
 * holds up nothing else. The next one comes five minutes later.
 */
#[Tries(1)]
#[Timeout(240)]
class ReadMail implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public function __construct(private readonly int $agencyId)
    {
        $this->onQueue('schedule');
    }

    public function uniqueId(): string
    {
        return (string) $this->agencyId;
    }

    public function handle(MailReader $reader): void
    {
        $email = Integration::for('email');
        if ($email?->isLinked()) {
            $reader->read($email);
        }
    }
}
