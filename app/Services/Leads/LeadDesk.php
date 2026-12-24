<?php

namespace App\Services\Leads;

use App\Enums\LeadStatus;
use App\Exceptions\UserFacing;
use App\Models\Lead;
use App\Models\LeadTransfer;
use App\Models\Trip;
use App\Models\User;
use App\Services\Activity;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * What a person does to a lead by hand: hand it over, close it, open it again.
 */
class LeadDesk
{
    public const LOST_REASONS = ['Price too high', 'Booked elsewhere', 'Travel dates changed', 'No reply after many tries', 'Destination not offered', 'Only asking', 'Wrong number', 'Visa or document problem', 'Other'];

    /** Labels a team can put on a lead. */
    public const LABELS = ['b2b' => 'B2B', 'b2c' => 'B2C', 'high_value' => 'High value', 'urgent' => 'Urgent', 'repeat' => 'Repeat'];

    public const PAUSE_REASONS = ['They complained', 'VIP, I handle them myself', 'Wrong number', 'They asked us to stop'];

    public function __construct(private readonly LeadTimeline $timeline, private readonly FollowUpLadder $ladder, private readonly LeadStory $story) {}

    public function transfer(Lead $lead, User $to, string $reason): LeadTransfer
    {
        if ($lead->assigned_to === $to->id) {
            throw new UserFacing("{$to->name} already has this lead.");
        }

        return DB::transaction(function () use ($lead, $to, $reason) {
            $lead->loadMissing(['assignee', 'trip']);
            $transfer = $lead->transfers()->create([
                'from_user_id' => $lead->assigned_to, 'to_user_id' => $to->id, 'created_by' => Auth::id(), 'stage' => $lead->status->label(),
                'reason' => $reason, 'handover' => ['summary' => $this->story->summary($lead), 'next' => $this->story->next($lead)],
            ]);
            $from = $lead->assignee?->name ?? 'nobody';
            $lead->update(['assigned_to' => $to->id]);
            // Work still to be done moves with the lead. Finished trips keep their owner.
            $lead->trips()->active()->get()->each(fn (Trip $trip) => $trip->update(['owner_id' => $to->id]));
            $lead->tasks()->pending()->where('kind', '<>', 'personal')->update(['assigned_to' => $to->id]);
            $this->timeline->add($lead, 'transfer', "Moved from {$from} to {$to->name}", $reason, $transfer);
            Activity::log('lead.transferred', "{$lead->name} moved from {$from} to {$to->name}.", $lead);

            return $transfer;
        });
    }

    public function markLost(Lead $lead, string $reason): void
    {
        if ($lead->status === LeadStatus::Won) {
            throw new UserFacing('This lead is booked. Cancel the booking instead.');
        }
        $lead->update(['status' => LeadStatus::Lost, 'lost_reason' => $reason, 'lost_at' => now(), 'needs_human' => false, 'needs_human_reason' => null]);
        $this->ladder->stop($lead, 'The lead was marked lost');
        $this->timeline->add($lead, 'status', 'Marked lost', $reason);
        Activity::log('lead.lost', "{$lead->name} was marked lost: {$reason}.", $lead);
    }

    public function reopen(Lead $lead): void
    {
        $lead->update([
            'status' => $lead->quoted_amount ? LeadStatus::Negotiating : ($lead->missingDetails() === [] ? LeadStatus::ReadyForItinerary : LeadStatus::InfoPending),
            'lost_reason' => null, 'lost_at' => null,
        ]);
        $this->timeline->add($lead, 'status', 'Opened again');
    }

    /** Push every waiting follow-up back. */
    public function snooze(Lead $lead, int $days): void
    {
        $pending = $lead->followUps()->where('status', 'pending')->get();
        if ($pending->isEmpty()) {
            throw new UserFacing('There is no follow-up to push back.');
        }
        $pending->each(fn ($followUp) => $followUp->update(['due_at' => $followUp->due_at->max(now())->addDays($days)]));
        $this->ladder->syncLead($lead);
        $this->timeline->add($lead, 'step', "Follow-up moved by {$days} ".($days === 1 ? 'day' : 'days'));
    }

    /** @param array{paused: bool, reason?: ?string, off?: array<int, string>, channels_off?: array<int, string>} $data */
    public function setAutomation(Lead $lead, array $data): void
    {
        $was = $lead->automationPaused();
        $lead->update(['automation' => Arr::only($data, ['paused', 'reason', 'off', 'channels_off'])]);
        if ($data['paused'] && ! $was) {
            $this->ladder->stop($lead, 'Automation was switched off');
            if (($data['reason'] ?? null) === 'They asked us to stop') {
                $lead->customer?->update(['marketing_paused_at' => now(), 'marketing_pause_reason' => 'Asked to stop']);
            }
            $this->timeline->add($lead, 'status', 'Automation switched off', $data['reason'] ?? null);
        } elseif (! $data['paused'] && $was) {
            $this->timeline->add($lead, 'status', 'Automation switched on');
        }
    }
}
