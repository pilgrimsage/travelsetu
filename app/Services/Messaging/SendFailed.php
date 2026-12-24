<?php

namespace App\Services\Messaging;

use RuntimeException;

/**
 * A channel refused or could not take a message.
 */
class SendFailed extends RuntimeException
{
    public function __construct(string $message, public readonly bool $canRetry = false)
    {
        parent::__construct($message);
    }
}
