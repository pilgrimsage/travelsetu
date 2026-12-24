<?php

namespace App\Services\Messaging;

use App\Models\Conversation;
use App\Models\Integration;
use App\Models\Message;

/**
 * Sends messages through one outside service. Add a channel by writing a class
 * for this contract and listing it in ChannelManager.
 */
interface ChannelGateway
{
    /**
     * Send the message and return the id the service gave it.
     *
     * @throws SendFailed
     */
    public function send(Conversation $conversation, Message $message, Integration $integration): string;

    /**
     * Make a harmless call to prove the saved credentials work.
     *
     * @throws SendFailed
     */
    public function check(Integration $integration): void;

    /**
     * Ask the service to send us what travellers write from now on.
     *
     * @throws SendFailed
     */
    public function listen(Integration $integration): void;
}
