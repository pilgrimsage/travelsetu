<?php

namespace Database\Seeders\Demo;

use App\Enums\Channel;
use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\User;
use App\Services\Itineraries\ItineraryBuilder;

/** Plans that wait for the traveller: one to approve, one with a question and one that ran out. */
class OpenPlans
{
    /** name, sent (day), valid until (day), question */
    private const PLANS = [
        ['Farida Khan', -2, 5, null],
        ['Bina Thomas', -3, 4, 'Could we stay one more night in Paro and start two days later?'],
        ['Jaya Prasad', -11, -3, null],
    ];

    public function __construct(private readonly ItineraryBuilder $builder) {}

    public function run(DemoData $data, User $owner): void
    {
        foreach (self::PLANS as [$name, $sent, $until, $question]) {
            $lead = Lead::query()->with('assignee')->firstWhere('name', $name);
            $template = $lead ? $this->builder->templateFor($lead) : null;
            if ($template === null) {
                continue;
            }
            $by = $lead->assignee ?? $owner;
            $lead->update(['pickup' => 'Bagdogra Airport', 'drop_off' => 'Bagdogra Airport']);
            $before = $lead->only(['status', 'next_follow_up_at', 'next_action']);
            $each = round($lead->quoted_amount / max(1, $lead->adults + $lead->children), 2);

            $version = $data->travel($data->at($sent, '16:40'), fn () => $this->builder->save($this->builder->start($template, $lead, $by), ['base_price' => $each, 'supplier_cost' => round($each * 0.8, 2)], $by));
            $data->travel($data->at($sent, '17:05'), fn () => $this->builder->send($version, $lead->phone ? Channel::WhatsApp : Channel::Email, null, $by));
            $version->refresh()->update(['valid_until' => $data->date($until), 'views' => 3, 'viewed_at' => $data->at($sent, '19:20')]);
            $lead->refresh()->update(['quote_valid_until' => $version->valid_until] + $before);
            if ($question !== null) {
                $data->travel($data->at($sent + 1, '11:15'), fn () => $this->builder->requestChange($version->load('itinerary.lead'), $question));
                $lead->refresh()->update(['status' => LeadStatus::Negotiating]);
            }
        }
    }
}
