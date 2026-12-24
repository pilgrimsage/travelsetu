<?php

namespace App\Services\Messaging;

use App\Enums\Channel;
use App\Exceptions\UserFacing;
use App\Models\Conversation;
use App\Models\Integration;
use App\Services\Messaging\Gateways\EmailGateway;
use App\Services\Messaging\Gateways\MetaPageGateway;
use App\Services\Messaging\Gateways\SandboxGateway;
use App\Services\Messaging\Gateways\WhatsAppGateway;

/**
 * Finds the connection and the gateway for a channel.
 */
class ChannelManager
{
    /** @var array<string, class-string<ChannelGateway>> */
    private const GATEWAYS = [
        'whatsapp' => WhatsAppGateway::class,
        'email' => EmailGateway::class,
        'facebook' => MetaPageGateway::class,
        'instagram' => MetaPageGateway::class,
    ];

    public function integration(Channel $channel): ?Integration
    {
        return isset(self::GATEWAYS[$channel->value]) ? Integration::for($channel->value) : null;
    }

    public function canSend(Channel $channel): bool
    {
        return (bool) $this->integration($channel)?->isUsable() && agency()->allows("channel.{$channel->value}");
    }

    /** Does AI answer new chats on this channel by itself, or write a draft for a person? */
    public function aiModeFor(Channel $channel): string
    {
        return agency()->allows('ai.auto') && ($this->integration($channel)?->config['auto_reply'] ?? true) ? 'auto' : 'draft';
    }

    /** Switch automatic answers for a channel, including the chats already open on it. */
    public function setAutoReply(Channel $channel, bool $on): void
    {
        $integration = $this->integration($channel) ?? throw new UserFacing("{$channel->label()} has no automatic replies.");
        if ($on && ! agency()->allows('ai.auto')) {
            throw new UserFacing('Automatic replies are not part of your plan. AI still writes drafts for you.');
        }
        $integration->update(['config' => ['auto_reply' => $on] + $integration->config]);
        Conversation::query()->where('channel', $channel)->where('kind', 'traveller')->where('ai_mode', $on ? 'draft' : 'auto')->update(['ai_mode' => $on ? 'auto' : 'draft']);
    }

    /** @return array{0: ChannelGateway, 1: Integration} */
    public function for(Channel $channel): array
    {
        $integration = $this->integration($channel);

        if ($integration === null) {
            throw new UserFacing("{$channel->label()} messages can't be sent from TravelSetu.");
        }
        if (! agency()->allows("channel.{$channel->value}")) {
            throw new UserFacing("{$channel->label()} is not part of your plan.");
        }
        if (! $integration->isUsable()) {
            throw new UserFacing("{$channel->label()} is not connected. Connect it in Settings, Connections.");
        }

        return [$this->gateway($integration), $integration];
    }

    public function gateway(Integration $integration): ChannelGateway
    {
        return app($integration->isSandbox() ? SandboxGateway::class : self::GATEWAYS[$integration->provider]);
    }

    /** The real gateway, for checking new credentials before they are switched on. */
    public function liveGateway(string $provider): ?ChannelGateway
    {
        return isset(self::GATEWAYS[$provider]) ? app(self::GATEWAYS[$provider]) : null;
    }
}
