<?php

namespace App\Services\Calls;

use App\Exceptions\UserFacing;
use App\Models\Call;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\User;
use App\Services\Ai\AiRunner;
use App\Services\Leads\FollowUpLadder;
use App\Services\Leads\LeadTimeline;
use App\Support\Sequence;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;

/**
 * Plans calls, places AI calls and keeps the record of every call.
 */
class CallDesk
{
    /** Nobody is called outside these hours, whatever the agency's own hours are. */
    public const FROM_HOUR = 10;

    public const TO_HOUR = 19;

    public const AIMS = ['Share the quote', 'Close the booking', 'Collect the advance', 'Collect the balance', 'Collect documents', 'Answer their objection', 'Confirm the itinerary', 'Just check in'];

    public function __construct(
        private readonly VoiceCaller $voice,
        private readonly LeadTimeline $timeline,
        private readonly FollowUpLadder $ladder,
        private readonly AiRunner $ai,
    ) {}

    /** @param array{by: string, stage?: string, aim: string, brief?: ?string, user_id?: ?int} $data */
    public function schedule(Lead $lead, CarbonImmutable $at, array $data): Call
    {
        if ($data['by'] === 'ai') {
            if ($this->ai->skipped('voice')) {
                throw new UserFacing('AI calls are switched off.');
            }
            $this->mustBeAllowed($lead);
            if (! $this->isCallingHour($at->setTimezone(agency()->timezone))) {
                throw new UserFacing('AI only calls between 10:00 and 19:00.');
            }
        }
        if ($at->isPast()) {
            throw new UserFacing('Pick a time that has not passed.');
        }
        $call = Call::query()->create([
            'ref' => Sequence::reference('call', 'C'), 'lead_id' => $lead->id, 'customer_id' => $lead->customer_id, 'user_id' => $data['by'] === 'human' ? ($data['user_id'] ?? $lead->assigned_to) : null,
            'by' => $data['by'], 'stage' => $data['stage'] ?? ($data['by'] === 'ai' ? 'ai_call' : 'human'), 'status' => 'scheduled', 'scheduled_for' => $at,
            'next_step' => $data['aim'], 'brief' => $data['brief'] ?? null, 'provider' => $data['by'] === 'ai' ? 'sandbox' : 'manual',
        ]);
        $this->timeline->add($lead, 'call', ($data['by'] === 'ai' ? 'AI call' : 'Call').' planned', $data['aim'], $call);

        return $call;
    }

    /** A person writes down a call they made, planned before or not. */
    public function log(Lead $lead, array $data, User $by, ?Call $planned = null): Call
    {
        if ($planned !== null && ($planned->status !== 'scheduled' || $planned->lead_id !== $lead->id)) {
            throw new UserFacing('This call was written down already.');
        }
        $call = $planned ?? new Call(['ref' => Sequence::reference('call', 'C'), 'lead_id' => $lead->id, 'customer_id' => $lead->customer_id, 'stage' => 'human']);
        $call->fill(Arr::only($data, ['outcome', 'interest', 'brief', 'promise', 'next_step', 'next_step_at', 'objection', 'budget_note', 'started_at', 'duration_seconds', 'stage']) + ['started_at' => now()])
            ->fill(['by' => 'human', 'user_id' => $by->id, 'status' => 'done', 'provider' => 'manual'])->save();
        $this->afterCall($call);

        return $call;
    }

    public function cancel(Call $call): void
    {
        if ($call->status !== 'scheduled') {
            throw new UserFacing('This call is not planned any more.');
        }
        $call->update(['status' => 'cancelled']);
        $call->lead && $this->timeline->add($call->lead, 'call', 'Planned call cancelled', null, $call);
    }

    /** Recordings and transcripts go after the days the agency has set. The summary stays. */
    public function forgetOld(): int
    {
        $old = Call::query()->where('started_at', '<', now()->subDays(max(1, (int) agency()->setting('calls.keep_days'))))
            ->where(fn ($q) => $q->whereNotNull('recording_path')->orWhereJsonLength('transcript', '>', 0))->limit(500)->get();
        foreach ($old as $call) {
            $call->recording_path && Storage::disk(config('travelsetu.private_disk'))->delete($call->recording_path);
            $call->update(['recording_path' => null, 'transcript' => [], 'highlights' => []]);
        }

        return $old->count();
    }

    public function placeNow(Call $call): Call
    {
        if ($call->status !== 'scheduled' || $call->by !== 'ai') {
            throw new UserFacing('This call has already been made.');
        }
        if ($this->ai->skipped('voice')) {
            throw new UserFacing('AI calls are switched off.');
        }
        // The sandbox rings nobody, so it may be tried at any hour.
        if ($this->ai->isLive('voice') && ! $this->isCallingHour(agency()->now())) {
            throw new UserFacing('AI only calls between 10:00 and 19:00.');
        }
        $call->loadMissing(['lead', 'customer']);
        $call->lead && $this->mustBeAllowed($call->lead);
        $call->update(['started_at' => now()]);
        $result = $this->voice->place($call);

        return $result === null ? $call : $this->finish($call, $result);
    }

    /** @param array<string, mixed> $result columns of the calls table */
    public function finish(Call $call, array $result): Call
    {
        // Without a yes to recording we keep the outcome and nothing else.
        if (($result['consent_given'] ?? null) === false) {
            $result = Arr::only($result, ['outcome', 'interest', 'duration_seconds', 'consent_given', 'next_step', 'next_step_at']);
        }
        $call->update($result + ['status' => 'done']);

        foreach (['voice' => $call->duration_seconds / 60, 'summary' => $call->transcript ? 1 : 0] as $key => $units) {
            $service = $units > 0 ? $this->ai->service($key) : null;
            $service && $this->ai->record($service, 'call', round($units, 2), lead: $call->lead);
        }
        $this->afterCall($call);

        return $call;
    }

    /** Leads the ladder has finished with and nobody has planned a call for. */
    public function waiting(): Builder
    {
        return Lead::query()->open()->whereHas('followUps', fn ($q) => $q->where('status', 'pending')->where('mode', 'manual')->where('due_at', '<=', now()))
            ->whereDoesntHave('calls', fn ($q) => $q->where('status', 'scheduled')->orWhere(fn ($q) => $q->where('started_at', '>', now()->subDay())))->orderBy('next_follow_up_at');
    }

    /** Plan an AI call for everyone who is waiting, ten minutes apart, inside calling hours. */
    public function runQueue(): int
    {
        if ($this->ai->skipped('voice')) {
            return 0;
        }
        $at = $this->nextCallingTime(agency()->now()->addMinutes(5));
        $planned = 0;
        foreach ($this->waiting()->limit(50)->get() as $lead) {
            if ($lead->automationPaused() || blank($lead->phone)) {
                continue;
            }
            $this->schedule($lead, $at, ['by' => 'ai', 'aim' => $lead->quoted_amount ? 'Answer their objection' : 'Just check in']);
            $at = $this->nextCallingTime($at->addMinutes(10));
            $planned++;
        }

        return $planned;
    }

    /** Place the AI calls whose time has come. Called every five minutes. */
    public function placeDue(): int
    {
        if ($this->ai->skipped('voice') || ! $this->isCallingHour(agency()->now())) {
            return 0;
        }
        $calls = Call::query()->with(['lead', 'customer'])->where('status', 'scheduled')->where('by', 'ai')->whereNull('started_at')->where('scheduled_for', '<=', now())->orderBy('scheduled_for')->limit(20)->get();
        foreach ($calls as $call) {
            try {
                $this->placeNow($call);
            } catch (UserFacing $e) {
                $call->update(['status' => 'cancelled', 'brief' => $e->getMessage()]);
            }
        }

        return $calls->count();
    }

    private function isCallingHour(CarbonImmutable $local): bool
    {
        return $local->hour >= self::FROM_HOUR && $local->hour < self::TO_HOUR;
    }

    private function nextCallingTime(CarbonImmutable $at): CarbonImmutable
    {
        if ($at->hour < self::FROM_HOUR) {
            return $at->setTime(self::FROM_HOUR, 0);
        }

        return $at->hour >= self::TO_HOUR ? $at->addDay()->setTime(self::FROM_HOUR, 0) : $at;
    }

    private function mustBeAllowed(Lead $lead): void
    {
        if (! agency()->allows('calls.ai')) {
            throw new UserFacing('AI calls are not part of your plan. Plan the call for someone in the team.');
        }
        if (blank($lead->phone)) {
            throw new UserFacing('This lead has no phone number.');
        }
        if ($lead->automationPaused()) {
            throw new UserFacing('Automation is switched off for this lead, so AI may not call.');
        }
        $busy = Call::query()->where('lead_id', $lead->id)->where('by', 'ai')->where('started_at', '>', now()->subDay())->where('outcome', 'connected')->exists();
        if ($busy) {
            throw new UserFacing('AI already spoke to this traveller in the last 24 hours.');
        }
    }

    private function afterCall(Call $call): void
    {
        $lead = $call->lead;
        if ($lead === null) {
            return;
        }
        $label = Call::OUTCOMES[$call->outcome] ?? 'Call made';
        $this->timeline->add($lead, 'call', ($call->by === 'ai' ? 'AI call: ' : 'Call: ').mb_strtolower($label), $call->brief, $call, at: $call->started_at);

        if ($call->outcome === 'connected') {
            $lead->followUps()->where('status', 'pending')->where('mode', 'manual')->get()->each(fn (FollowUp $f) => $this->ladder->complete($f, reason: 'Spoke on the phone'));
            $lead->refresh();
        }
        $lead->fill(array_filter(['ai_suggestion' => $call->next_step]));
        if ($call->next_step_at) {
            $lead->tasks()->create(['title' => ($call->next_step ?: 'Call back').', '.$lead->name, 'kind' => 'reminder', 'due_at' => $call->next_step_at, 'assigned_to' => $lead->assigned_to, 'created_by' => $call->user_id]);
        }
        $lead->save();
    }
}
