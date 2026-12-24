<?php

namespace App\Ai\Agents;

use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Promptable;

/**
 * The smallest possible question, to test an API key.
 */
#[MaxTokens(1000)]
#[Timeout(30)]
class KeyCheck implements Agent
{
    use Promptable;

    public function instructions(): string
    {
        return 'Answer with one word.';
    }
}
