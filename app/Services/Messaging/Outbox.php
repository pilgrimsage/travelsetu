<?php

namespace App\Services\Messaging;

use App\Enums\Channel;
use App\Enums\LeadStatus;
use App\Exceptions\UserFacing;
use App\Jobs\SendMessage;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Services\Leads\FollowUpLadder;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The only way a message leaves TravelSetu. It stores the message, checks the
 * channel's rules, keeps the lead up to date and queues the actual sending.
 */
class Outbox
{
    public function __construct(
        private readonly ChannelManager $channels,
        private readonly FollowUpLadder $ladder,
        private readonly UpdateWording $wording,
    ) {}

    /**
     * @param  array{
     *     subject?: ?string, type?: string, attachments?: array<int, array<string, mixed>>, meta?: array<string, mixed>,
     *     template?: ?MessageTemplate, values?: array<string, string>, starts_ladder?: bool,
     *     show_as?: string,  What the inbox shows instead of the text, for one-time codes.
     * }  $options
     */
    public function send(Conversation $conversation, string $body, string $author = 'user', ?User $user = null, array $options = []): Message
    {
        [, $integration] = $this->channels->for($conversation->channel);
        $conversation->loadMissing(['lead', 'customer']);

        $meta = $options['meta'] ?? [];
        $meta['testing'] = $integration->isSandbox();
        $template = $options['template'] ?? null;
        $isLate = ! $integration->isSandbox() && ! $conversation->isWithinReplyWindow();
        $isWrapped = false;
        $files = $options['attachments'] ?? [];

        if ($isLate) {
            if ($conversation->channel !== Channel::WhatsApp) {
                throw new UserFacing("{$conversation->channel->label()} only lets you answer within 24 hours of the traveller's last message.");
            }
            // One-time codes may not travel in this wording, so those go by another channel.
            if ($template === null && ! isset($options['show_as'])) {
                $template = $this->wording->approved();
                $isWrapped = $template !== null;
            }
            if ($template?->approval !== 'approved') {
                throw new UserFacing('It is more than 24 hours since this traveller wrote. WhatsApp now only accepts wording that Meta has approved. Check your standard message in Settings, Connections.');
            }
        }

        if (isset($options['show_as'])) {
            $meta['secret'] = encrypt($body);
            $body = $options['show_as'];
        }

        // Chat apps take one file for each message. In approved wording the files are links.
        $more = $conversation->channel === Channel::Email || $isLate ? [] : array_splice($files, 1);

        return DB::transaction(function () use ($conversation, $body, $author, $user, $options, $meta, $template, $isLate, $isWrapped, $files, $more) {
            $message = $conversation->messages()->create([
                'user_id' => $user?->id,
                'direction' => 'out',
                'author' => $author,
                'type' => $options['type'] ?? ($conversation->channel === Channel::Email ? 'email' : 'text'),
                'subject' => $options['subject'] ?? null,
                'body' => $body,
                'attachments' => $files,
                'status' => 'queued',
                'meta' => $meta,
            ]);
            if ($isLate) {
                $values = $isWrapped ? $this->wording->values($conversation, $body, $message->attachmentLinks()) : ($options['values'] ?? []);
                // The inbox shows what the traveller will really read.
                $body = $template->textWith($values);
                $message->update(['body' => $body, 'meta' => $meta + ['template' => $this->templatePayload($template, $values)]]);
            }

            // Any answer replaces the drafts that were waiting.
            $conversation->messages()->where('status', 'draft')->delete();
            $conversation->update([
                'last_message_at' => now(),
                'last_message_preview' => Str::limit(($author === 'ai' ? 'AI: ' : 'You: ').$body, 120),
            ] + ($author === 'user' ? ['needs_human' => false, 'needs_human_reason' => null, 'unread_count' => 0] : []));

            if ($conversation->lead) {
                $this->updateLead($conversation->lead, $author, $options['starts_ladder'] ?? in_array($author, ['user', 'ai'], true));
            }
            $conversation->customer?->update(['last_contacted_at' => now()]);

            SendMessage::dispatch($message->id)->afterCommit();
            foreach ($more as $file) {
                $this->send($conversation, $file['name'], $author, $user, ['attachments' => [$file], 'starts_ladder' => false]);
            }

            return $message;
        });
    }

    /** Keep a suggested reply for a person to check. Only the newest is kept. */
    public function draft(Conversation $conversation, string $body, array $meta = []): Message
    {
        $conversation->messages()->where('status', 'draft')->delete();

        return $conversation->messages()->create([
            'direction' => 'out', 'author' => 'ai', 'type' => 'text', 'body' => $body, 'status' => 'draft', 'meta' => $meta,
        ]);
    }

    /**
     * Write to someone on the best channel that will take the message. Returns
     * null, with a reason, when nothing can be sent.
     *
     * @return array{0: ?Message, 1: ?string}
     */
    public function reach(Lead|Customer $person, string $body, array $options = [], string $author = 'system', ?User $user = null): array
    {
        $reason = "There is no phone number or email for {$person->name}.";

        foreach ($this->conversationsFor($person) as $conversation) {
            try {
                return [$this->send($conversation, $body, $author, $user, $options), null];
            } catch (UserFacing $e) {
                $reason = $e->getMessage();
            }
        }

        return [null, $reason];
    }

    /** Every way to reach a person, the most recently used one first. */
    public function conversationsFor(Lead|Customer $person): array
    {
        $existing = $person->conversations()->orderByRaw('last_inbound_at is null, last_inbound_at desc')->get()->all();
        $has = array_map(fn (Conversation $c) => $c->channel, $existing);

        foreach ([Channel::WhatsApp, Channel::Email] as $channel) {
            $conversation = in_array($channel, $has, true) ? null : ($person instanceof Lead ? $this->open($person, $channel) : $this->openForCustomer($person, $channel));
            if ($conversation) {
                $existing[] = $conversation;
            }
        }

        return $existing;
    }

    /** Find or start the conversation with a lead on one channel. */
    public function open(Lead $lead, Channel $channel): ?Conversation
    {
        $address = match ($channel) {
            Channel::WhatsApp => $lead->phone_norm,
            Channel::Email => $lead->email,
            default => null,
        };

        if ($address === null) {
            return $lead->conversations()->where('channel', $channel)->first();
        }

        $conversation = Conversation::query()->firstOrCreate(
            ['channel' => $channel, 'external_id' => $address],
            ['lead_id' => $lead->id, 'customer_id' => $lead->customer_id, 'contact_name' => $lead->name],
        );
        // A chat follows the person: when the old enquiry is over, it moves to the new one.
        $current = $conversation->lead_id === $lead->id ? $lead : $conversation->lead;
        if ($current === null || ($current->id !== $lead->id && ($current->status->isClosed() || $current->isFinished()))) {
            $conversation->update(['lead_id' => $lead->id, 'customer_id' => $lead->customer_id]);
            $current = $lead;
        }

        return $conversation->setRelation('lead', $current);
    }

    /** Find or start the conversation with a past customer. */
    public function openForCustomer(Customer $customer, Channel $channel): ?Conversation
    {
        $address = $channel === Channel::WhatsApp ? Phone::normalise($customer->phone) : ($channel === Channel::Email ? $customer->email : null);

        if ($address === null) {
            return $customer->conversations()->where('channel', $channel)->first();
        }

        return Conversation::query()->firstOrCreate(
            ['channel' => $channel, 'external_id' => $address],
            ['customer_id' => $customer->id, 'contact_name' => $customer->name],
        );
    }

    private function updateLead(Lead $lead, string $author, bool $startsLadder): void
    {
        $lead->last_outbound_at = now();
        $lead->first_replied_at ??= now();
        if ($author === 'user') {
            $lead->needs_human = false;
            $lead->needs_human_reason = null;
        }
        if ($lead->status === LeadStatus::New) {
            $lead->status = $lead->missingDetails() === [] ? LeadStatus::ReadyForItinerary : LeadStatus::InfoPending;
        }
        $lead->save();

        if ($startsLadder) {
            $this->ladder->restart($lead);
        }
    }

    private function templatePayload(MessageTemplate $template, array $values): array
    {
        preg_match_all('/\{(\w+)\}/', $template->body, $found);

        $parameters = array_map(
            fn (string $name) => ['type' => 'text', 'parameter_name' => $name, 'text' => (string) ($values[$name] ?? '')],
            array_values(array_unique($found[1])),
        );

        return array_filter([
            'name' => $template->name,
            'language' => ['code' => $template->language],
            'components' => $parameters === [] ? null : [['type' => 'body', 'parameters' => $parameters]],
        ]);
    }
}
