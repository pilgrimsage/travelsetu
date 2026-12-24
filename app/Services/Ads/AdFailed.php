<?php

namespace App\Services\Ads;

use RuntimeException;

/** An ad platform refused something, or could not be reached. The message is written for people. */
class AdFailed extends RuntimeException
{
    public function __construct(string $message, public readonly bool $canRetry = false)
    {
        parent::__construct($message);
    }
}
