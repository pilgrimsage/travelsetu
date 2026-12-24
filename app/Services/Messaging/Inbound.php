<?php

namespace App\Services\Messaging;

use App\Enums\Channel;
use App\Enums\LeadStatus;
use App\Jobs\AnswerMessage;
use App\Jobs\FetchFiles;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Outreach;
use App\Services\Leads\FollowUpLadder;
use App\Services\Leads\LeadIntake;
use App\Services\Leads\LeadTimeline;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Everything that happens when a traveller writes to the agency, whatever the
 * channel. Webhooks, the website form and the sandbox tool all end up here.
 */
class Inbound
{
    public function __construct(
        private readonly LeadIntake $intake,
        private readonly LeadTimeline $timeline,
        private readonly FollowUpLadder $ladder,
        private readonly ChannelManager $channels,
    ) {}

    /**
     * @param  array{
     *     provider?: string, provider_message_id?: string, subject?: ?string, attachments?: array<int, array<string, mixed>>, sent_at?: CarbonInterface, meta?: array<string, mixed>,
     *     lead?: array<string, mixed>,  Details for the lead, when this message starts a new one.
     *     answer?: bool,  False when AI should leave this one alone.
     * }  $extra
     */
    public function receive(Channel $channel, string $address, ?string $name, ?string $body, array $extra = []): Message
    {
        $message = DB::transaction(function () use ($channel, $address, $name, $body, $extra) {
            $conversation = Conversation::query()->firstOrCreate(
                ['channel' => $channel, 'external_id' => $address],
                ['contact_name' => $name ?: $address, 'ai_mode' => $this->channels->aiModeFor($channel)],
            );

            // Services deliver the same message more than once. Ignore repeats.
            if (isset($extra['provider_message_id'])) {
                $known = Message::query()->where('provider', $extra['provider'] ?? 'unknown')->where('provider_message_id', $extra['provider_message_id'])->first();
                if ($known !== null) {
                    return $known->setAttribute('is_repeat', true);
                }
            }

            // A supplier writing back is not a new enquiry.
            $lead = $conversation->isSupplier() ? null : $this->leadFor($conversation, $channel, $address, $name, $body, $extra['lead'] ?? []);

            $message = $conversation->messages()->create([
                'direction' => 'in',
                'author' => 'traveller',
                'type' => $channel === Channel::Email ? 'email' : (($extra['attachments'] ?? []) === [] ? 'text' : 'file'),
                'subject' => $extra['subject'] ?? null,
                'body' => $body,
                'attachments' => $extra['attachments'] ?? [],
                'status' => 'received',
                'provider' => $extra['provider'] ?? null,
                'provider_message_id' => $extra['provider_message_id'] ?? null,
                'meta' => $extra['meta'] ?? [],
                'sent_at' => $extra['sent_at'] ?? now(),
            ]);

            $conversation->fill([
                'lead_id' => $lead?->id,
                'customer_id' => $lead?->customer_id,
                'unread_count' => $conversation->unread_count + 1,
                'last_message_at' => now(),
                'last_inbound_at' => now(),
                'last_message_preview' => Str::limit((string) ($body ?: 'Sent a file'), 120),
            ])->save();

            $lead && $this->updateLead($lead, $body);

            return $message;
        });

        if ($message->getAttribute('is_repeat') || $message->conversation->isSupplier()) {
            return $message;
        }

        if (array_filter($message->attachments, fn (array $file) => isset($file['source'])) !== []) {
            FetchFiles::dispatch($message->id)->afterCommit();
        }
        if ($extra['answer'] ?? true) {
            AnswerMessage::dispatch($message->id)->afterCommit();
        }

        return $message;
    }

    /** The open lead this message belongs to, or a new one. */
    private function leadFor(Conversation $conversation, Channel $channel, string $address, ?string $name, ?string $body, array $details): Lead
    {
        $lead = $conversation->lead;
        if ($lead === null || $lead->isFinished()) {
            // Someone we are already talking to, who now writes on another channel for the first time.
            $column = ['whatsapp' => 'phone_norm', 'email' => 'email'][$channel->value] ?? null;
            $lead = $column ? Lead::query()->open()->where($column, $address)->latest('id')->first() : null;
        }

        if ($lead === null) {
            return $this->intake->capture($details + [
                'name' => $name ?: ($channel === Channel::WhatsApp ? '+'.$address : $address),
                'channel' => $channel,
                'phone' => $channel === Channel::WhatsApp ? '+'.$address : null,
                'email' => $channel === Channel::Email ? $address : null,
                'handle' => $address,
                'source' => "Organic, {$channel->label()}",
                'first_message' => $body ?: 'Sent a file',
            ], openConversation: false, followsRules: false);
        }

        if ($lead->status->isClosed()) {
            $was = $lead->status->label();
            $lead->fill(['status' => LeadStatus::InfoPending, 'lost_at' => null, 'lost_reason' => null])->save();
            $this->timeline->add($lead, 'status', 'Opened again', "The traveller wrote after the lead was marked {$was}.");
        }
        // They know us already, and now an ad brought them back.
        if (isset($details['ad_trace'])) {
            $lead->ad_trace ??= $details['ad_trace'];
            $lead->save();
            $this->timeline->add($lead, 'step', "Came back through an ad: {$details['source']}");
        }

        return $lead;
    }

    private function updateLead(Lead $lead, ?string $body): void
    {
        $lead->last_inbound_at = now();
        $lead->save();
        $this->ladder->stop($lead, 'The traveller replied');

        if (LeadTimeline::soundsAgreed($body)) {
            $this->timeline->add($lead, 'agreed', 'Traveller agreed', $body, agreed: true);
        }

        $customer = $lead->customer;
        if ($customer !== null) {
            if (preg_match('/^\s*(stop|unsubscribe|band karo|mat bhejo)\s*[.!]*\s*$/iu', (string) $body)) {
                $customer->update(['marketing_paused_at' => now(), 'marketing_pause_reason' => 'Asked to stop']);
            }
            Outreach::query()->where('customer_id', $customer->id)->whereNull('replied_at')->where('sent_at', '>', now()->subDays(14))
                ->update(['replied_at' => now(), 'opened_at' => DB::raw('coalesce(opened_at, now())')]);
        }
    }
}
