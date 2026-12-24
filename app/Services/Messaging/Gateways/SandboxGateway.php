<?php

namespace App\Services\Messaging\Gateways;

use App\Models\Conversation;
use App\Models\Integration;
use App\Models\Message;
use App\Services\Messaging\ChannelGateway;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Accepts every message and sends nothing. For demos, tests and agencies that
 * have not connected a channel yet.
 */
class SandboxGateway implements ChannelGateway
{
    public function send(Conversation $conversation, Message $message, Integration $integration): string
    {
        Log::info('Sandbox message, nothing was sent', [
            'channel' => $conversation->channel->value, 'conversation' => $conversation->id, 'message' => $message->id,
        ]);

        return 'sandbox-'.Str::uuid();
    }

    public function check(Integration $integration): void {}

    public function listen(Integration $integration): void {}
}
