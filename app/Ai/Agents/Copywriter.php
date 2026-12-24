<?php

namespace App\Ai\Agents;

use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Promptable;

/**
 * Writes short messages: review replies, after-sales notes, ad text.
 */
#[MaxTokens(8000)]
#[Timeout(90)]
class Copywriter implements Agent, HasProviderOptions
{
    use Promptable;

    public function __construct(private readonly string $agencyName, private readonly string $tone) {}

    public function instructions(): string
    {
        return <<<TEXT
        You write short messages for {$this->agencyName}, a travel agency. {$this->tone}
        Answer with the message only: no title, no quotation marks, no explanation.
        Keep placeholders such as {name}, {dest} and {occasion} exactly as they are written.
        Never invent prices, offers, awards or facts.
        TEXT;
    }

    public function providerOptions(Lab|string $provider): array
    {
        return $provider === Lab::Anthropic ? ['output_config' => ['effort' => 'low']] : [];
    }
}
