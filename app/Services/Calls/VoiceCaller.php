<?php

namespace App\Services\Calls;

use App\Models\Call;

/**
 * Places an AI voice call. Only the sandbox version exists today. To go live,
 * write a class for your voice provider (Exotel, Twilio, Bland and others),
 * bind it in AppServiceProvider and save the result in the provider's webhook
 * with CallDesk::finish().
 */
interface VoiceCaller
{
    /**
     * Start the call. Return the result when it is known at once, or null when
     * the provider reports it later.
     *
     * @return array<string, mixed>|null see CallDesk::finish()
     */
    public function place(Call $call): ?array;
}
