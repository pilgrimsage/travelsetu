<?php

namespace App\Services\Leads;

use App\Enums\Channel;
use App\Jobs\LookAtLead;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Referral;
use Illuminate\Support\Facades\DB;

/** Somebody who filled in a form: on the agency's website, on its booking page or inside an ad. */
class FormEnquiry
{
    public function __construct(private readonly LeadIntake $intake, private readonly LeadTimeline $timeline) {}

    /**
     * Somebody who asks twice for the same trip stays one lead.
     *
     * @param  array<string, mixed>  $data  Lead columns
     * @param  string  $form  Where they filled it in, for the timeline
     * @param  bool  $greet  Send the first message
     */
    public function receive(array $data, ?Campaign $campaign = null, ?Customer $friend = null, string $form = 'the website form', bool $greet = true): Lead
    {
        $known = $this->openLead($data);
        if ($known !== null) {
            return DB::transaction(function () use ($known, $data, $form) {
                $blank = array_filter($data, fn ($value, $key) => filled($value) && blank($known->{$key}), ARRAY_FILTER_USE_BOTH);
                $this->intake->revise($known, $blank);
                $known->update(['needs_human' => true, 'needs_human_reason' => "They wrote again through {$form}."]);
                $this->timeline->add($known, 'enquiry', "Wrote again through {$form}", $data['requests'] ?? null);
                LookAtLead::after($known, $data['requests'] ?? null);

                return $known;
            });
        }

        $lead = $this->intake->capture($data + [
            'channel' => Channel::Website, 'campaign_id' => $campaign?->id, 'source' => $campaign?->name ?? ($friend ? 'Referral' : 'Website'),
        ], openConversation: false);

        if ($friend !== null && $friend->id !== $lead->customer_id) {
            $this->link($friend, $lead);
        }
        $greet && $this->intake->greet($lead);

        return $lead;
    }

    /**
     * Somebody who books a call without an enquiry. The booking itself is
     * confirmed in a message, so no first message goes out.
     *
     * @param  array<string, mixed>  $data  Lead columns
     */
    public function fromBooking(array $data): Lead
    {
        return $this->intake->capture($data + ['channel' => Channel::Website, 'source' => 'Booking page', 'first_message' => 'Booked a call on the booking page.'], openConversation: false);
    }

    /** An open enquiry of the same person that could be this one. */
    public function openLead(array $data): ?Lead
    {
        $lead = $this->intake->duplicatesOf($data['phone'] ?? null, $data['email'] ?? null);
        if ($lead === null || ! $lead->status->isOpen()) {
            return null;
        }
        $isSamePlace = blank($lead->destination) || blank($data['destination'] ?? null) || strcasecmp($lead->destination, $data['destination']) === 0;

        return $isSamePlace ? $lead : null;
    }

    /** Count the friend for the customer who sent them. */
    private function link(Customer $friend, Lead $lead): void
    {
        $referral = Referral::query()->where('customer_id', $friend->id)->where('status', 'asked')->latest('id')->first() ?? new Referral(['customer_id' => $friend->id]);
        $referral->fill(['lead_id' => $lead->id, 'name' => $lead->name, 'phone' => $lead->phone, 'status' => 'received'])->save();
        $lead->labels = [...$lead->labels, 'referral'];
        $lead->save();
        $this->timeline->add($lead, 'step', "Sent to us by {$friend->name}", source: $referral);
    }
}
