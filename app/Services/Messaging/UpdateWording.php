<?php

namespace App\Services\Messaging;

use App\Enums\Channel;
use App\Exceptions\UserFacing;
use App\Models\Conversation;
use App\Models\MessageTemplate;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * One WhatsApp text that can carry any news about a trip. When a traveller has
 * not written for 24 hours, WhatsApp only takes wording it has approved, so
 * payment reminders and other updates travel inside this one.
 */
class UpdateWording
{
    private const NAME = 'trip_update';

    private const BODY = 'Hello {name}, this is {agency} about your trip. {update} Reply here if you have a question.';

    private const MAX_LENGTH = 600;

    public function __construct(private readonly ChannelManager $channels) {}

    public function approved(): ?MessageTemplate
    {
        return $this->query()->where('approval', 'approved')->latest('id')->first();
    }

    /** The newest one, whatever WhatsApp said about it. */
    public function latest(): ?MessageTemplate
    {
        return $this->query()->latest('id')->first();
    }

    /** Ask WhatsApp to approve it, unless that already happened. */
    public function submit(User $by): MessageTemplate
    {
        $latest = $this->latest();
        if (in_array($latest?->approval, ['waiting', 'approved'], true) && $latest->external_id !== null) {
            return $latest;
        }
        [$gateway, $integration] = $this->channels->for(Channel::WhatsApp);
        $template = new MessageTemplate([
            'name' => self::NAME.'_'.now()->format('ymdHi'), 'channel' => 'whatsapp', 'category' => 'utility', 'language' => 'en', 'body' => self::BODY, 'approval' => 'waiting', 'created_by' => $by->id,
        ]);
        try {
            $template->external_id = $integration->isSandbox() ? null : $gateway->submitTemplate($integration, $template);
        } catch (SendFailed $e) {
            throw new UserFacing("WhatsApp did not take the standard message: {$e->getMessage()}");
        }
        $template->approval = $integration->isSandbox() ? 'approved' : 'waiting';
        $template->save();

        return $template;
    }

    /**
     * WhatsApp does not allow line breaks inside a placeholder.
     *
     * @param  array<int, array{url: string}>  $files
     * @return array{name: string, agency: string, update: string}
     */
    public function values(Conversation $conversation, string $text, array $files = []): array
    {
        $name = $conversation->lead?->firstName() ?? (strtok((string) $conversation->contact_name, ' ') ?: 'there');
        $text = preg_replace('/^(hi|hello|dear|namaste)\s+[^,.!\n]{1,60}[,.!]\s*/iu', '', trim($text));
        $text = Str::limit(trim((string) preg_replace('/\s+/u', ' ', $text)), self::MAX_LENGTH);
        if ($text !== '' && ! preg_match('/[.!?…]$|\bhttps?:\S+$/u', $text)) {
            $text .= '.';
        }

        return ['name' => $name, 'agency' => agency()->name, 'update' => trim(implode(' ', [Str::ucfirst($text), ...array_column($files, 'url')])) ?: 'There is news for you.'];
    }

    private function query()
    {
        return MessageTemplate::query()->where('channel', 'whatsapp')->where('body', self::BODY);
    }
}
