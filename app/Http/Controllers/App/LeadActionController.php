<?php

namespace App\Http\Controllers\App;

use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\Note;
use App\Models\User;
use App\Services\Activity;
use App\Services\Automation\Automations;
use App\Services\Leads\FollowUpLadder;
use App\Services\Leads\Funnel;
use App\Services\Leads\LeadDesk;
use App\Services\Leads\LeadStory;
use App\Services\Leads\LeadTimeline;
use App\Services\Payments\Bookings;
use App\Support\Pan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** The buttons on the lead page. */
class LeadActionController extends Controller
{
    public function lost(Request $request, Lead $lead, LeadDesk $desk): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Choose why this lead was lost.']);
        $desk->markLost($lead, $data['reason']);

        return $this->done("{$lead->name} was marked lost.");
    }

    public function reopen(Lead $lead, LeadDesk $desk): RedirectResponse
    {
        $desk->reopen($lead);

        return $this->done("{$lead->name} is open again.");
    }

    public function transfer(Request $request, Lead $lead, LeadDesk $desk): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', Rule::exists('users', 'id')->where('agency_id', agency()->id)->where('is_active', true)],
            'reason' => ['required', 'string', 'max:500'],
        ], ['user_id.required' => 'Choose who takes over.', 'reason.required' => 'Say why, so the next person knows.']);
        $to = User::query()->findOrFail($data['user_id']);
        $desk->transfer($lead, $to, $data['reason']);

        return $this->done("{$to->name} now has {$lead->name}.");
    }

    public function labels(Request $request, Lead $lead): RedirectResponse
    {
        // A rule may have put another label on it. A person can take that off, but not add it to other leads.
        $data = $request->validate(['labels' => ['present', 'array'], 'labels.*' => [Rule::in([...array_keys(LeadDesk::LABELS), ...$lead->labels])]]);
        $lead->update(['labels' => array_values(array_unique($data['labels']))]);

        return $this->done('Labels saved.');
    }

    public function automation(Request $request, Lead $lead, LeadDesk $desk): RedirectResponse
    {
        $data = $request->validate([
            'paused' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:255'],
            'off' => ['array'], 'off.*' => ['string', 'exists:automations,key'],
            'channels_off' => ['array'], 'channels_off.*' => ['string', 'max:20'],
        ]);
        $desk->setAutomation($lead, $data + ['reason' => null, 'off' => [], 'channels_off' => []]);

        return $this->done($data['paused'] ? "Nothing automatic goes to {$lead->firstName()} now." : 'Automation is on for this lead.');
    }

    public function snooze(Request $request, Lead $lead, LeadDesk $desk): RedirectResponse
    {
        $days = $request->validate(['days' => ['required', 'integer', 'between:1,60']])['days'];
        $desk->snooze($lead, (int) $days);

        return $this->done('The follow-up was moved.');
    }

    /** Tick the current follow-up, skip it, or plan the next one by hand. */
    public function followUp(Request $request, Lead $lead, FollowUpLadder $ladder, LeadTimeline $timeline): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['done', 'skip', 'plan'])],
            'at' => ['required_if:action,plan', 'nullable', 'date_format:Y-m-d\TH:i'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], ['at.required_if' => 'Pick a day and time.']);

        if ($data['action'] === 'plan') {
            $at = agency()->localTime($data['at']);
            if ($at->isPast()) {
                throw new UserFacing('Pick a time that has not passed.');
            }
            $ladder->plan($lead, $at);

            return $this->done('Follow-up planned for '.$at->format('j M, g:i A').'.');
        }

        $next = $lead->followUps()->where('status', 'pending')->orderBy('due_at')->first() ?? throw new UserFacing('There is no follow-up waiting.');
        $ladder->complete($next, $data['action'] === 'done' ? 'done' : 'skipped', $data['note'] ?? null);
        $timeline->add($lead, 'step', FollowUpLadder::rung($next->rung)['label'].($data['action'] === 'done' ? ' done' : ' skipped'), $data['note'] ?? null, $next);

        return $this->done('Follow-up updated.');
    }

    /** The traveller said yes: make the trip, its invoices and the payment link. */
    public function confirm(Request $request, Lead $lead, Bookings $bookings, Automations $automations): RedirectResponse
    {
        $request->merge(['pan' => Pan::clean($request->input('pan'))]);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'starts_on' => ['required', 'date', 'after_or_equal:'.agency()->today()->toDateString()],
            'nights' => ['required', 'integer', 'between:1,90'],
            'adults' => ['required', 'integer', 'between:1,500'],
            'children' => ['nullable', 'integer', 'between:0,200'],
            'total' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'advance' => ['required', 'numeric', 'gt:0', 'lte:total'],
            'balance_due_on' => ['nullable', 'date', 'before_or_equal:starts_on'],
            'itinerary_version_id' => ['nullable', 'integer', 'exists:itinerary_versions,id'],
            'send_link' => ['boolean'],
            'collect_tcs' => ['sometimes', 'boolean'],
            'tcs_note' => ['nullable', 'string', 'max:200'],
            'pan' => ['nullable', 'regex:'.Pan::PATTERN],
        ], ['starts_on.after_or_equal' => 'The trip can’t start in the past.', 'balance_due_on.before_or_equal' => 'The balance must be due before the trip starts.', 'pan.regex' => Pan::MESSAGE]);
        $trip = $bookings->confirm($lead, $data, $request->user());

        return $this->done("Booking {$trip->ref} was made. ".($automations->whyFailed('advance_link', "invoice-{$trip->invoices()->oldest('id')->value('id')}") ?? 'It moves on when the advance is paid.'));
    }

    public function plan(Request $request, Lead $lead, Funnel $funnel): RedirectResponse
    {
        $user = Rule::exists('users', 'id')->where('agency_id', agency()->id);
        $data = $request->validate([
            'lanes' => ['sometimes', 'array:'.implode(',', array_keys(Funnel::LANES))],
            'lanes.*' => ['array', 'max:30'],
            'lanes.*.*.id' => ['required', 'string', 'max:60'],
            'lanes.*.*.title' => ['required', 'string', 'max:120'],
            'lanes.*.*.done' => ['required', 'boolean'],
            'lanes.*.*.note' => ['nullable', 'string', 'max:500'],
            'lanes.*.*.date' => ['nullable', 'date_format:Y-m-d'],
            'lanes.*.*.time' => ['nullable', 'date_format:H:i'],
            'lanes.*.*.user_id' => ['nullable', 'integer', $user],
            'lanes.*.*.task_id' => ['nullable', 'integer'],
            'rules' => ['sometimes', 'array', 'max:20'],
            'rules.*.kind' => ['required', Rule::in(['do', 'no', 'prefer'])],
            'rules.*.text' => ['required', 'string', 'max:200'],
            'busy_from' => ['sometimes', 'nullable', 'date_format:H:i', 'required_with:busy_to'],
            'busy_to' => ['sometimes', 'nullable', 'date_format:H:i', 'after:busy_from'],
        ], ['busy_to.after' => 'The end must be later than the start.']);
        $funnel->savePlan($lead, $data, $request->user());

        return $this->done('Saved.');
    }

    public function resetPlan(Lead $lead): RedirectResponse
    {
        $lead->tasks()->pending()->whereIn('id', collect($lead->plan?->lanes)->flatten(1)->pluck('task_id')->filter())->delete();
        $lead->plan?->delete();

        return $this->done('The plan is back to your agency’s funnel.');
    }

    public function note(Request $request, Lead $lead): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:3000'], 'pinned' => ['boolean']], ['body.required' => 'Write something first.']);
        $lead->noteList()->create(['user_id' => $request->user()->id, 'body' => $data['body'], 'is_pinned' => $data['pinned'] ?? false]);

        return $this->done('Note saved.');
    }

    public function removeNote(Lead $lead, Note $note): RedirectResponse
    {
        abort_unless($note->subject_type === $lead->getMorphClass() && $note->subject_id === $lead->id, 404);
        $note->delete();

        return $this->done('Note removed.');
    }

    /** Something that happened outside TravelSetu, such as an agreement in person. */
    public function event(Request $request, Lead $lead, LeadTimeline $timeline): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['agreed', 'sent', 'money', 'call', 'note'])],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:2000'],
        ]);
        $timeline->add($lead, $data['kind'], $data['title'], $data['body'] ?? null, agreed: $data['kind'] === 'agreed');

        return $this->done('Added to the timeline.');
    }

    public function agree(Lead $lead, LeadEvent $event): RedirectResponse
    {
        $this->mustBelong($lead, $event);
        if ($event->locked_at) {
            throw new UserFacing('This entry is locked as proof, so it can’t be changed.');
        }
        $event->update(['is_agreed' => ! $event->is_agreed]);

        return $this->done($event->is_agreed ? 'Marked as agreed.' : 'No longer marked as agreed.');
    }

    /** Freeze the record so far. There is no way back, which is the point. */
    public function lock(Lead $lead, LeadTimeline $timeline): RedirectResponse
    {
        $count = $timeline->lock($lead);
        Activity::log('lead.locked', "The record of {$lead->name} was locked as proof.", $lead);

        return $this->done($count ? "{$count} entries are now locked as proof." : 'Everything is already locked.');
    }

    public function proof(Lead $lead, LeadStory $story): Response
    {
        Activity::log('lead.proof', "The proof of {$lead->name} was downloaded.", $lead);

        return response($story->proof($lead), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="proof-'.$lead->ref.'.pdf"']);
    }

    private function mustBelong(Lead $lead, LeadEvent $record): void
    {
        abort_unless($record->lead_id === $lead->id, 404);
    }
}
