<?php

namespace Database\Seeders\Demo;

use App\Enums\Channel;
use App\Enums\LeadStatus;
use App\Models\Campaign;
use App\Models\Conversation;
use App\Models\FollowUp;
use App\Models\ItineraryVersion;
use App\Models\Lead;
use App\Models\User;
use App\Services\Itineraries\ItineraryBuilder;
use App\Services\Leads\FollowUpLadder;
use App\Services\Leads\LeadDesk;
use App\Services\Leads\LeadIntake;
use App\Services\Leads\LeadTimeline;
use Carbon\CarbonImmutable;

/**
 * The twenty enquiries the team is working on, with their chats and quotes.
 */
class EnquiryPart
{
    public function __construct(
        private readonly LeadIntake $intake,
        private readonly ItineraryBuilder $builder,
        private readonly LeadDesk $desk,
        private readonly LeadTimeline $timeline,
        private readonly FollowUpLadder $ladder,
    ) {}

    public function run(DemoData $data, User $owner): void
    {
        $rows = collect($data->rows['leads'])->sortBy(fn ($row) => [$row['at'], $row['time']]);
        foreach ($rows as $row) {
            $this->capture($data, $row);
        }
        foreach ($data->rows['conversations'] as $row) {
            empty($row['supplier']) && $this->chat($data, $row);
        }
        foreach ($rows as $row) {
            $this->quote($data, $row);
            $this->settle($data, $row);
        }
    }

    private function capture(DemoData $data, array $row): void
    {
        $data->travel($data->at($row['at'], $row['time']), function () use ($data, $row) {
            $first = collect($data->rows['conversations'])->first(fn ($c) => $c['lead'] === $row['no'] && empty($c['supplier']));
            $data->leads[$row['no']] = $this->intake->capture([
                'name' => $row['name'], 'email' => $row['email'], 'phone' => $row['phone'], 'language' => $row['language'], 'channel' => $row['channel'],
                'source' => $row['source'], 'destination' => $row['destination'], 'travel_date' => $data->date($row['travel'])->toDateString(),
                'date_flexibility' => $row['flexibility'], 'nights' => $row['nights'], 'adults' => $row['adults'], 'children' => $row['children'],
                'trip_type' => $row['type'], 'hotel_category' => $row['hotel'] ?? null, 'pickup' => $row['pickup'] ?? null, 'drop_off' => $row['drop'] ?? null,
                'budget_per_person' => $row['budget'] ?? null, 'notes' => $data->fill($row['notes'] ?? null), 'labels' => $row['labels'] ?? [],
                'campaign_id' => isset($row['campaign']) ? Campaign::query()->where('name', $row['campaign'])->value('id') : null,
                'assigned_to' => $data->team[$row['agent']]->id, 'first_message' => $data->fill($first['messages'][0]['text'] ?? null),
            ], openConversation: false);
            isset($row['company']) && $data->leads[$row['no']]->customer->update(['company' => $row['company']]);
        });
    }

    private function chat(DemoData $data, array $row): void
    {
        $lead = $data->leads[$row['lead']];
        $channel = match ($row['channel']) {
            'website' => Channel::Email,
            'phone' => Channel::WhatsApp,
            default => Channel::from($row['channel']),
        };
        // Someone who travelled before already has a chat, and it carries on.
        $conversation = Conversation::query()->updateOrCreate(['channel' => $channel, 'external_id' => match ($channel) {
            Channel::Email => $lead->email,
            Channel::WhatsApp => $lead->phone_norm,
            default => 'sandbox-'.$lead->id,
        }], [
            'lead_id' => $lead->id, 'customer_id' => $lead->customer_id, 'contact_name' => $lead->name,
            'ai_mode' => $channel === Channel::Email ? 'draft' : 'auto', 'unread_count' => (end($row['messages'])['by'] ?? null) === 'traveller' ? ($row['unread'] ?? 0) : 0,
        ]);

        self::write($conversation, $data, $row['messages'], $data->team);
        if (isset($row['draft'])) {
            $conversation->messages()->create(['direction' => 'out', 'author' => 'ai', 'body' => $data->fill($row['draft']), 'status' => 'draft']);
        }

        $out = collect($row['messages'])->where('by', '<>', 'traveller')->map(fn ($m) => $data->at($m['at'], $m['time']));
        $in = collect($row['messages'])->where('by', 'traveller')->map(fn ($m) => $data->at($m['at'], $m['time']));
        $lead->fill([
            'first_replied_at' => $lead->first_replied_at ?? collect([$out->min(), $lead->created_at->addMinutes(12)])->filter()->min(),
            'last_outbound_at' => collect([$lead->last_outbound_at, $out->max()])->filter()->max(),
            'last_inbound_at' => collect([$lead->last_inbound_at, $in->max()])->filter()->max(),
        ])->save();
    }

    /** Write a chat with the times it happened. Also used for suppliers. */
    public static function write(Conversation $conversation, DemoData $data, array $messages, array $team): void
    {
        foreach ($messages as $line) {
            $at = $data->at($line['at'], $line['time']);
            $isIn = $line['by'] === 'traveller';
            $message = $conversation->messages()->make([
                'direction' => $isIn ? 'in' : 'out', 'author' => $line['by'], 'type' => $conversation->channel === Channel::Email ? 'email' : 'text',
                'body' => $data->fill($line['text']), 'status' => $isIn ? 'received' : 'read', 'provider' => 'sandbox', 'sent_at' => $at,
                'delivered_at' => $isIn ? null : $at->addSeconds(4), 'read_at' => $isIn ? null : $at->addMinutes(3),
                'user_id' => $line['by'] === 'user' ? ($conversation->lead?->assigned_to ?? $team['maya']->id) : null,
            ]);
            $message->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
        }

        $last = $conversation->messages()->where('status', '<>', 'draft')->orderByDesc('created_at')->first();
        $conversation->forceFill([
            'created_at' => $conversation->messages()->min('created_at'), 'last_message_at' => $last->created_at,
            'last_message_preview' => mb_substr(match ($last->author) {
                'ai' => 'AI: ', 'user' => 'You: ', default => ''
            }.$last->body, 0, 200),
            'last_inbound_at' => $conversation->messages()->where('direction', 'in')->max('created_at'),
        ])->save();
    }

    /** Send the plan when a master exists for the place, else only note the amount. */
    private function quote(DemoData $data, array $row): void
    {
        $lead = $data->leads[$row['no']]->refresh();
        if (empty($row['quoted'])) {
            return;
        }
        $agent = $data->team[$row['agent']];
        $when = $data->at($row['at'] + 1, '17:35')->max($lead->created_at->addHours(2));
        $template = $this->builder->templateFor($lead);

        if ($template === null) {
            $data->travel($when, function () use ($lead, $row, $data) {
                $lead->update(['quoted_amount' => $row['quoted'], 'package_name' => $row['destination'], 'quote_valid_until' => $data->date(3), 'status' => LeadStatus::ItinerarySent]);
                $this->timeline->add($lead, 'sent', 'Quote sent', $row['destination'].', '.agency()->money($row['quoted']).' in total');
            });

            return;
        }

        $version = $data->travel($when->subMinutes(25), fn () => $this->price($this->builder->start($template, $lead, $agent), $row['quoted'], $agent));
        $channel = $lead->conversations()->oldest('id')->first()->channel;
        $data->travel($when, fn () => $this->builder->send($version, $channel === Channel::Email ? Channel::Email : Channel::WhatsApp, null, $agent));
        $version->refresh()->update(['viewed_at' => $when->addMinutes(48), 'views' => mt_rand(2, 6), 'valid_until' => $data->date(mt_rand(2, 7))]);
        $lead->refresh()->update(['quote_valid_until' => $version->valid_until]);

        // The Santorini couple asked for a change, so they are on their second version.
        if ($row['no'] === 3) {
            $second = $data->travel($data->at(-4, '12:20'), fn () => $this->builder->save($version, ['content' => ['closing' => 'We have asked the hotel to hold a caldera view room.'] + $version->content], $agent));
            $data->travel($data->at(-4, '12:45'), fn () => $this->builder->send($second->setRelation('itinerary', $second->itinerary->load('lead')), Channel::WhatsApp, 'Here is version 2 with the caldera view room, Aisha.', $agent));
        }
    }

    private function price(ItineraryVersion $version, float $total, User $agent): ItineraryVersion
    {
        $each = round($total / max(1, $version->adults + $version->children), 2);

        return tap($this->builder->save($version, ['base_price' => $each, 'supplier_cost' => round($each * 0.8, 2)], $agent))->update(['total' => $total]);
    }

    /** Bring every lead to the state it has today. */
    private function settle(DemoData $data, array $row): void
    {
        $lead = $data->leads[$row['no']]->refresh();
        $last = $lead->last_inbound_at ?? $lead->created_at;

        // Follow-ups made while the past was replayed belong to the past.
        FollowUp::query()->where('lead_id', $lead->id)->delete();
        $lead->forceFill(['next_follow_up_at' => null, 'next_action' => null])->save();

        if ($row['status'] === 'lost') {
            $data->travel($last->addMinutes(20), fn () => $this->desk->markLost($lead, $row['lost']));
        } elseif ($row['status'] === 'dormant') {
            $lead->update(['status' => LeadStatus::Dormant, 'lost_reason' => null]);
        } elseif ($row['status'] !== 'won') {
            $lead->update(['status' => LeadStatus::from($row['status'])]);
            in_array($row['no'], [4, 8, 9, 10, 11], true) && $this->followUps($lead, $lead->last_outbound_at, $data);
        }
        if (in_array($row['no'], [5, 6], true)) {
            $lead->update(['needs_human' => true, 'needs_human_reason' => $row['no'] === 5 ? 'Ready for a quote, send the itinerary.' : 'Asked for a call.']);
        }
        $lead->update(['ai_suggestion' => $lead->ai_suggestion ?: $this->intake->suggestion($lead)]);
    }

    /** The rungs that have passed are sent, the ones ahead are waiting. */
    private function followUps(Lead $lead, ?CarbonImmutable $from, DemoData $data): void
    {
        if ($from === null) {
            return;
        }
        foreach (config('travelsetu.ladder') as $rung) {
            $due = agency()->daytime($from->addHours($rung['after_hours']));
            $isPast = $rung['mode'] === 'auto' && $due->isPast();
            FollowUp::query()->create([
                'lead_id' => $lead->id, 'rung' => $rung['key'], 'mode' => $rung['mode'], 'due_at' => $due,
                'status' => $isPast ? 'sent' : 'pending', 'completed_at' => $isPast ? $due->addMinutes(2) : null,
            ]);
        }
        $this->ladder->syncLead($lead->refresh());
    }
}
