<?php

namespace App\Services\Ai;

use App\Ai\Agents\ConversationSummariser;
use App\Ai\Agents\InboxWriter;
use App\Enums\LeadStatus;
use App\Exceptions\UserFacing;
use App\Models\Conversation;
use App\Models\Integration;
use App\Models\ItineraryTemplate;
use App\Models\ItineraryVersion;
use App\Models\Lead;
use App\Models\Message;
use App\Models\PriceItem;
use App\Services\Automation\Automations;
use App\Services\Calendar\SlotFinder;
use App\Services\Leads\LeadIntake;
use App\Services\Messaging\Outbox;
use App\Services\Payments\Tcs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Reads a traveller's message, fills in the lead and answers.
 *
 * The answer goes out on its own only when all of this is true: the agency's
 * plan includes automatic replies, the chat is set to automatic, the lead is
 * not paused, no person is needed, and every price in the text is approved.
 * In every other case it waits as a draft.
 */
class InboxAssistant
{
    /** More than this and we are probably talking to another machine. */
    private const ANSWERS_AN_HOUR = 20;

    public function __construct(
        private readonly AiRunner $ai,
        private readonly SandboxWriter $sandbox,
        private readonly TripDetails $reader,
        private readonly PriceGuard $guard,
        private readonly Outbox $outbox,
        private readonly Automations $automations,
        private readonly SlotFinder $slots,
        private readonly LeadIntake $intake,
        private readonly Tcs $tcs,
    ) {}

    public function answer(Message $incoming): ?Message
    {
        $conversation = $incoming->conversation;
        $lead = $conversation->lead;

        if ($this->ai->skipped('chat') || $conversation->ai_mode === 'off' || ! $lead->allowsAutomation('first_reply') || ! $this->automations->isOn('first_reply')) {
            return null;
        }
        // AI can't look at pictures or listen to voice notes.
        if (blank($incoming->body) && $incoming->attachments !== []) {
            $this->askForPerson($conversation, $lead, 'They sent a file without a word');

            return null;
        }
        if ($this->ai->isOverLimit()) {
            $this->askForPerson($conversation, $lead, 'Your plan\'s AI replies for this month are used up');

            return null;
        }
        if ($conversation->messages()->where('author', 'ai')->where('created_at', '>', now()->subHour())->count() >= self::ANSWERS_AN_HOUR) {
            $this->askForPerson($conversation, $lead, 'AI has already answered '.self::ANSWERS_AN_HOUR.' times in an hour');

            return null;
        }

        $reply = $this->write($conversation, $lead, (string) $incoming->body);
        $this->learn($lead, $reply->details);

        $strange = $this->guard->unknownAmounts($reply->text, $this->allowedAmounts($conversation, $lead));
        $reason = $reply->needsHuman ? $reply->reason : ($strange !== [] ? 'AI wrote a price that is not in your price list' : null);
        if ($reason !== null) {
            $this->askForPerson($conversation, $lead, $reason);
        }

        $this->automations->count('first_reply');

        $sendsItself = $reason === null && ! $conversation->needs_human && $conversation->ai_mode === 'auto' && agency()->allows('ai.auto');
        // Built-in replies may run automatically in a simulator, never on a live channel.
        if ($sendsItself && ($this->ai->isLive('chat') || Integration::for($conversation->channel->value)?->isSandbox())) {
            try {
                return $this->outbox->send($conversation, $reply->text, 'ai');
            } catch (UserFacing $e) {
                $this->askForPerson($conversation, $lead, $e->getMessage());
            }
        }

        return $this->outbox->draft($conversation, $reply->text, array_filter(['reason' => $reason, 'prices' => $strange]));
    }

    /** A fresh suggestion for the reply box, on request. */
    public function suggest(Conversation $conversation): Message
    {
        if ($this->ai->skipped('chat')) {
            throw new UserFacing('Enable chat in AI and costs first.');
        }

        $lead = $conversation->lead ?? throw new UserFacing('Link this chat to a lead first.');
        if ($this->ai->isOverLimit()) {
            throw new UserFacing('Your plan\'s AI replies for this month are used up.');
        }

        $last = $conversation->messages()->where('direction', 'in')->latest('id')->value('body');
        $reply = $this->write($conversation, $lead, (string) $last);
        $strange = $this->guard->unknownAmounts($reply->text, $this->allowedAmounts($conversation, $lead));

        return $this->outbox->draft($conversation, $reply->text, array_filter([
            'reason' => $strange !== [] ? 'Check the price before you send this' : $reply->reason, 'prices' => $strange,
        ]));
    }

    /** Summary panel in the inbox. */
    public function summarise(Conversation $conversation): array
    {
        if ($this->ai->skipped('summary')) {
            throw new UserFacing('Enable summary in AI and costs first.');
        }

        $lead = $conversation->lead ?? throw new UserFacing('Link this chat to a lead first.');

        if ($this->ai->isLive('summary')) {
            try {
                $response = $this->ai->run('summary', new ConversationSummariser, $this->transcript($conversation, 60), 'chat_summary', $lead);
                $summary = collect(['summary', 'mood', 'intent', 'objection', 'next_step'])->mapWithKeys(fn ($key) => [$key => (string) $response[$key]])->all();
            } catch (AiUnavailable $e) {
                throw new UserFacing('The AI provider did not answer. Check the key in Settings, AI and costs.');
            }
        } else {
            $summary = $this->sandbox->summarise($lead, $conversation);
        }

        $conversation->update(['summary' => $summary, 'summarised_at' => now()]);

        return $summary;
    }

    private function write(Conversation $conversation, Lead $lead, string $incoming): Reply
    {
        $places = $this->places();
        $prices = $this->pricesFor($lead);
        $slots = $this->offerSlots($lead);

        if ($this->ai->isLive('chat')) {
            try {
                $response = $this->ai->run('chat', new InboxWriter(agency()->name, (string) agency()->setting('ai.tone')), $this->brief($conversation, $lead, $prices, $slots), 'reply', $lead);
                $details = array_filter((array) $response['details'], fn ($value) => $value !== '' && $value !== 0 && $value !== null && $value !== 0.0);

                return new Reply(trim((string) $response['reply']), (bool) $response['needs_human'], ((string) $response['reason']) ?: null, $details);
            } catch (AiUnavailable) {
                return new Reply("Thank you for your message, {$lead->firstName()}. Our consultant will answer you shortly.", true, 'The AI provider did not answer');
            }
        }

        $details = $this->reader->read($incoming, $places, agency()->today());
        $known = clone $lead;
        $this->fill($known, $details);
        if ($service = $this->ai->service('chat')) {
            $this->ai->record($service, 'reply', 1, lead: $lead);
        }

        return $this->sandbox->reply($known, $incoming, $details, $this->pricesFor($known), $slots, $lead->last_outbound_at === null);
    }

    /** Save what the traveller told us, without overwriting anything. */
    private function learn(Lead $lead, array $details): void
    {
        $this->fill($lead, $details);
        $lead->ai_suggestion = $this->intake->suggestion($lead);

        if (in_array($lead->status, [LeadStatus::New, LeadStatus::InfoPending], true) && $lead->missingDetails() === []) {
            $lead->status = LeadStatus::ReadyForItinerary;
        }
        $lead->save();
    }

    private function fill(Lead $lead, array $details): void
    {
        foreach (['destination', 'travel_date', 'nights', 'adults', 'children', 'budget_per_person', 'hotel_category', 'trip_type'] as $field) {
            if (blank($details[$field] ?? null) || filled($lead->{$field}) && $lead->{$field} !== 0) {
                continue;
            }
            if ($field === 'travel_date') {
                $date = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', (string) $details[$field]), null, false);
                if (! $date || $date->lt(agency()->today())) {
                    continue;
                }
                $details[$field] = $date;
            }
            $lead->{$field} = $details[$field];
        }
    }

    private function askForPerson(Conversation $conversation, Lead $lead, string $reason): void
    {
        $conversation->update(['needs_human' => true, 'needs_human_reason' => $reason]);
        $lead->update(['needs_human' => true, 'needs_human_reason' => $reason]);
    }

    /** @return array<int, string> three free call times for big or complex trips */
    private function offerSlots(Lead $lead): array
    {
        $amount = (float) $this->automations->config('offer_call', 'amount', 200000);
        $isBig = ($lead->value() ?? 0) >= $amount;

        if (! $isBig || ! $this->automations->isOn('offer_call') || ! $lead->allowsAutomation('offer_call')
            || $lead->appointments()->exists() || ($lead->gates['call_offered'] ?? false)) {
            return [];
        }
        $slots = $this->slots->free(3, spread: true);
        if ($slots->isEmpty()) {
            return [];
        }
        $lead->update(['gates' => ['call_offered' => true] + $lead->gates]);
        $this->automations->count('offer_call');

        return $slots->map(fn ($slot) => $slot->format('D j M, g:i A'))->all();
    }

    /** @return Collection<int, PriceItem> approved prices that fit the lead */
    private function pricesFor(Lead $lead): Collection
    {
        $prices = PriceItem::query()->where('status', 'approved')
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', agency()->today()))
            ->orderBy('name')->get();

        if (! $lead->destination) {
            return collect();
        }

        $words = array_filter(preg_split('/[\s,+\/—-]+/u', mb_strtolower($lead->destination)) ?: [], fn ($word) => mb_strlen($word) > 3);
        $fits = $prices->filter(fn (PriceItem $item) => collect($words)->contains(
            fn ($word) => str_contains(mb_strtolower($item->destination.' '.$item->name), $word),
        ));

        return $fits->sortBy(fn (PriceItem $item) => [
            $item->category === 'package' ? 0 : 1,
            $lead->nights !== null && $item->nights !== null ? abs($item->nights - $lead->nights) : 99,
        ])->values();
    }

    /** @return array<int, float> */
    private function allowedAmounts(Conversation $conversation, Lead $lead): array
    {
        $quote = $this->currentQuote($lead);

        return array_filter([
            ...$this->pricesFor($lead)->pluck('price')->all(),
            $lead->quoted_amount, $lead->booked_amount, $lead->budget_per_person, $quote?->price_per_person, $quote?->total,
            ...$lead->invoices()->pluck('amount')->map(fn ($a) => (float) $a)->all(),
            ...$this->guard->amounts($conversation->messages()->where('direction', 'in')->latest('id')->limit(20)->pluck('body')->implode("\n")),
        ]);
    }

    private function currentQuote(Lead $lead): ?ItineraryVersion
    {
        return ItineraryVersion::query()->whereHas('itinerary', fn ($q) => $q->where('lead_id', $lead->id))
            ->whereIn('status', ['sent', 'approved'])->latest('id')->first();
    }

    /** @return array<int, string> */
    private function places(): array
    {
        return ItineraryTemplate::query()->masters()->pluck('destination')
            ->merge(PriceItem::query()->where('status', 'approved')->whereNotNull('destination')->pluck('destination'))
            ->unique()->values()->all();
    }

    private function brief(Conversation $conversation, Lead $lead, Collection $prices, array $slots): string
    {
        $quote = $this->currentQuote($lead);
        $facts = array_filter([
            'Name' => $lead->name, 'Destination' => $lead->destination, 'Travel date' => $lead->travel_date?->toDateString(),
            'Nights' => $lead->nights, 'Adults' => $lead->adults, 'Children' => $lead->children ?: null,
            'Budget per person' => $lead->budget_per_person, 'Hotel' => $lead->hotel_category, 'Status' => $lead->status->label(),
        ]);

        $parts = [
            'Today is '.agency()->now()->format('l, j F Y').'.',
            "Known about this traveller:\n".collect($facts)->map(fn ($value, $key) => "- {$key}: {$value}")->implode("\n"),
            'Still missing: '.(implode(', ', $lead->missingDetails()) ?: 'nothing').'.',
            "Approved prices:\n".($prices->take(8)->map(fn (PriceItem $p) => '- '.$p->name.': '.agency()->money($p->price)." per {$p->unit}".($p->season ? " ({$p->season})" : ''))->implode("\n") ?: '- none for this destination'),
            'Current quote: '.($quote?->total ? agency()->money($quote->price_per_person).' per person, '.agency()->money($quote->total).' in total, valid until '.($quote->valid_until?->toDateString() ?? 'not set') : 'none sent yet').'.',
        ];
        if ($warning = $this->tcs->warning($lead->destination)) {
            $parts[] = "Not in these prices: {$warning} Say so when they ask what it costs in total.";
        }
        if ($slots !== []) {
            $parts[] = 'Offer a free call and list these open times: '.implode('; ', $slots).'.';
        }
        $parts[] = "Conversation so far, oldest first:\n".$this->transcript($conversation, 20);

        return implode("\n\n", $parts);
    }

    private function transcript(Conversation $conversation, int $limit): string
    {
        return $conversation->messages()->real()->latest('id')->limit($limit)->get()->reverse()
            ->map(fn (Message $m) => ($m->isIncoming() ? 'Traveller: ' : 'Agency: ').($m->body ?: '[sent '.implode(', ', array_column($m->attachments, 'name')).']'))->implode("\n");
    }
}
