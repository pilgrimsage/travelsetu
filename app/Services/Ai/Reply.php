<?php

namespace App\Services\Ai;

/**
 * What a writer came back with for one incoming message.
 */
final class Reply
{
    /** @param array<string, mixed> $details */
    public function __construct(
        public readonly string $text,
        public readonly bool $needsHuman = false,
        public readonly ?string $reason = null,
        public readonly array $details = [],
    ) {}
}
