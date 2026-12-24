<?php

namespace App\Services\Leads;

use App\Enums\Channel;
use App\Enums\LeadStatus;
use App\Jobs\GreetLead;
use App\Jobs\LookAtLead;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\Lead;
use App\Services\Automation\Automations;
use App\Services\Messaging\Outbox;
use App\Support\Phone;
use App\Support\Sequence;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Turns an enquiry from anywhere into a lead: matches the person to a customer
 * record, gives the lead a reference and an owner, and starts its timeline.
 */
class LeadIntake
{
    public function __construct(
        private readonly LeadRouter $router,
        private readonly LeadTimeline $timeline,
        private readonly Automations $automations,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Lead columns, plus first_message and born_on.
     * @param  bool  $followsRules  False for a list that is read in, and for a chat, where the rules run right before the answer
     */
    public function capture(array $data, bool $openConversation = true, bool $followsRules = true): Lead
    {
        return DB::transaction(function () use ($data, $openConversation, $followsRules) {
            $channel = $data['channel'] instanceof Channel ? $data['channel'] : Channel::from($data['channel']);
            $customer = $this->customerFor($data);

            $campaign = isset($data['campaign_id']) ? Campaign::query()->find($data['campaign_id']) : null;

            $lead = new Lead(Arr::except($data, ['first_message', 'channel', 'assigned_to']));
            $lead->fill([
                'ref' => Sequence::reference('lead'),
                'channel' => $channel,
                'customer_id' => $customer->id,
                'source' => $data['source'] ?? ($campaign ? $campaign->name : $channel->label()),
                'status' => $data['status'] ?? LeadStatus::New,
                'assigned_to' => $data['assigned_to'] ?? $this->router->next()?->id,
            ]);
            if ($customer->trips()->exists() && ! $lead->hasLabel('repeat')) {
                $lead->labels = [...$lead->labels, 'repeat'];
            }
            $value = $lead->value();
            if ($value !== null && $value >= agency()->setting('leads.high_value_amount') && ! $lead->hasLabel('high_value')) {
                $lead->labels = [...$lead->labels, 'high_value'];
            }
            $lead->ai_suggestion = $this->suggestion($lead);
            $lead->save();

            $this->timeline->add($lead, 'enquiry', "Enquiry on {$channel->label()}", $data['first_message'] ?? $lead->requests, at: $lead->created_at);

            if ($openConversation && in_array($channel, Channel::inbox(), true)) {
                app(Outbox::class)->open($lead, $channel);
            }
            $followsRules && LookAtLead::after($lead, $data['first_message'] ?? null);

            return $lead->setRelation('customer', $customer);
        });
    }

    /**
     * Send the first message to someone who filled in a form or came from an
     * ad, after the wait set in Settings, New leads.
     */
    public function greet(Lead $lead): void
    {
        $wait = agency()->setting('leads.reply_within_seconds');
        // The switch is about people from ads. Someone from the website only depends on the wait.
        $isStopped = ($lead->campaign_id !== null || $lead->ad_trace !== null) && ! $this->automations->isOn('ad_lead_reply');

        if ($wait === null || $isStopped) {
            $lead->update(['needs_human' => true, 'needs_human_reason' => 'New enquiry. Nobody has written to them yet.']);

            return;
        }
        GreetLead::dispatch($lead->id)->delay(now()->addSeconds((int) $wait));
    }

    /** Change details by hand. The next step and the quote status follow. */
    public function revise(Lead $lead, array $data): Lead
    {
        $lead->fill(Arr::except($data, ['assigned_to', 'channel', 'campaign_id']));
        if (in_array($lead->status, [LeadStatus::New, LeadStatus::InfoPending, LeadStatus::ReadyForItinerary], true)) {
            $complete = $lead->missingDetails() === [];
            $lead->status = $complete ? LeadStatus::ReadyForItinerary : ($lead->status === LeadStatus::ReadyForItinerary ? LeadStatus::InfoPending : $lead->status);
            $lead->ai_suggestion = $this->suggestion($lead);
        }
        $lead->save();
        LookAtLead::after($lead);

        return $lead;
    }

    /** Open leads and customers that look like the same person. */
    public function duplicatesOf(?string $phone, ?string $email): ?Lead
    {
        $norm = Phone::normalise($phone);
        $email = $email ? mb_strtolower(trim($email)) : null;
        if ($norm === null && $email === null) {
            return null;
        }

        return Lead::query()->where(function ($q) use ($norm, $email) {
            $norm && $q->orWhere('phone_norm', $norm);
            $email && $q->orWhere('email', $email);
        })->latest('id')->first();
    }

    /** The best next step for the team, read from where the lead stands now. */
    public function suggestion(Lead $lead): ?string
    {
        return match ($lead->status) {
            LeadStatus::Lost, LeadStatus::Dormant => null,
            LeadStatus::Won => $this->afterWinning($lead),
            LeadStatus::ItinerarySent, LeadStatus::Negotiating => match (true) {
                $lead->confirmed_at !== null => 'Booking confirmed. Waiting for the advance.',
                $lead->quote_valid_until?->lt(agency()->today()) => 'The quote has run out. Check the price and send a fresh one.',
                $lead->status === LeadStatus::Negotiating => 'They are deciding. Answer their last question, then ask for a yes.',
                default => 'The plan is with them. Ask what they think of it, or offer a call.',
            },
            default => $this->askFor($lead),
        };
    }

    private function afterWinning(Lead $lead): ?string
    {
        $trip = $lead->trips()->where('status', '<>', 'cancelled')->latest('id')->first();

        return match (true) {
            $trip === null => null,
            $trip->ends_on->lt(agency()->today()) => $trip->review()->whereNotNull('submitted_at')->exists() ? 'They are back and happy to hear from you. Offer their next trip.' : 'They are back. Ask how it went.',
            $trip->starts_on->lte(agency()->today()) => 'They are travelling now. Check in with them once.',
            $trip->pack_sent_at !== null => 'The travel pack is with them. Wish them a good trip the day before.',
            default => 'Advance is in. Ask for travel documents and book the suppliers.',
        };
    }

    private function askFor(Lead $lead): string
    {
        $missing = $lead->missingDetails();

        if ($missing === []) {
            return 'All details are in. Send an itinerary now.';
        }

        $list = array_values($missing);
        $last = array_pop($list);

        return 'Still missing: '.($list ? implode(', ', $list).' and '.$last : $last).'. Ask in one message.';
    }

    private function customerFor(array $data): Customer
    {
        if (isset($data['customer_id'])) {
            return Customer::query()->findOrFail($data['customer_id']);
        }

        $norm = Phone::normalise($data['phone'] ?? null);
        $email = isset($data['email']) ? mb_strtolower(trim($data['email'])) : null;

        $customer = ($norm ? Customer::query()->where('phone_norm', $norm)->first() : null)
            ?? ($email ? Customer::query()->where('email', $email)->first() : null);

        if ($customer === null) {
            return Customer::query()->create([
                'name' => $data['name'], 'phone' => $data['phone'] ?? null, 'email' => $email,
                'language' => $data['language'] ?? null, 'source' => $data['source'] ?? null,
                'born_on' => $data['born_on'] ?? null,
            ]);
        }

        // Fill gaps, never overwrite what the team already knows.
        $customer->phone ??= $data['phone'] ?? null;
        $customer->email ??= $email;
        $customer->save();

        return $customer;
    }
}
