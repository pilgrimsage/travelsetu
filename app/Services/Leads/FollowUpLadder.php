<?php

namespace App\Services\Leads;

use App\Models\FollowUp;
use App\Models\Lead;
use App\Services\Automation\Automations;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Keeps a quiet lead warm. The clock starts at our last message and stops the
 * moment the traveller answers, books or is closed.
 *
 *   7h, 24h, 72h, 168h   automatic messages
 *   192h                 a person calls. AI may book the slot, never dial.
 */
class FollowUpLadder
{
    public function __construct(private readonly Automations $automations) {}

    /** Start again from now. Called after every message a person or AI sends. */
    public function restart(Lead $lead): void
    {
        $this->stop($lead, 'A newer message was sent');

        if (! $lead->status->isOpen() || $lead->confirmed_at !== null || ! $this->isOnFor($lead)) {
            return;
        }

        $from = now();
        foreach (config('travelsetu.ladder') as $rung) {
            FollowUp::query()->create([
                'lead_id' => $lead->id,
                'rung' => $rung['key'],
                'mode' => $rung['mode'],
                'due_at' => agency()->daytime($from->addHours($rung['after_hours'])),
            ]);
        }

        $this->syncLead($lead);
    }

    public function stop(Lead $lead, string $reason): void
    {
        FollowUp::query()->where('lead_id', $lead->id)->where('status', 'pending')
            ->update(['status' => 'cancelled', 'reason' => $reason, 'completed_at' => now()]);
        $this->syncLead($lead);
    }

    public function complete(FollowUp $followUp, string $status = 'done', ?string $reason = null, ?int $messageId = null): void
    {
        $followUp->update([
            'status' => $status, 'reason' => $reason, 'message_id' => $messageId, 'completed_at' => now(), 'completed_by' => Auth::id(),
        ]);
        $this->syncLead($followUp->lead);
    }

    /** Copy the next rung onto the lead, which lists and filters read. */
    public function syncLead(Lead $lead): void
    {
        $next = FollowUp::query()->where('lead_id', $lead->id)->where('status', 'pending')->orderBy('due_at')->first();
        $lead->next_follow_up_at = $next?->due_at;
        $lead->next_action = $next ? self::rung($next->rung)['label'] : null;
        $lead->save();
    }

    public function isOnFor(Lead $lead): bool
    {
        return $this->automations->isOn('follow_up_ladder') && $lead->allowsAutomation('follow_up_ladder');
    }

    /** A follow-up a person plans by hand. It replaces the reminders still to come. */
    public function plan(Lead $lead, CarbonInterface $at): FollowUp
    {
        $this->stop($lead, 'A person planned the next step');
        $followUp = FollowUp::query()->create(['lead_id' => $lead->id, 'rung' => 'planned', 'mode' => 'manual', 'due_at' => $at]);
        $this->syncLead($lead);

        return $followUp;
    }

    /** Automatic rungs that are due now. Rows are locked so two workers can't send twice. */
    public function claimDue(int $limit = 100): array
    {
        return DB::transaction(function () use ($limit) {
            $due = FollowUp::query()
                ->where('status', 'pending')->where('mode', 'auto')->where('due_at', '<=', now())
                ->orderBy('due_at')->limit($limit)->lock('for update skip locked')->get();

            $due->each(fn (FollowUp $f) => $f->update(['status' => 'sending']));

            return $due->modelKeys();
        });
    }

    public static function rung(string $key): array
    {
        return collect(config('travelsetu.ladder'))->firstWhere('key', $key) ?? ['key' => $key, 'label' => 'Planned follow-up', 'message' => null, 'mode' => 'manual', 'after_hours' => 0];
    }
}
