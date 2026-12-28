<?php

namespace App\Http\Controllers\App;

use App\Enums\LeadStatus;
use App\Enums\PipelineStage;
use App\Enums\TripStatus;
use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Models\Lead;
use App\Models\Message;
use App\Services\Leads\LeadDesk;
use App\Services\Leads\LeadRecord;
use App\Services\Leads\LeadTable;
use App\Services\Leads\LeadTimeline;
use App\Services\Payments\Bookings;
use App\Services\Payments\Invoices;
use App\Support\DateRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Every open deal, the one that needs a call soonest on top. */
class PipelineController extends Controller
{
    public function index(Request $request, LeadRecord $record, Bookings $bookings, Invoices $invoices): Response
    {
        $range = DateRange::fromRequest($request, 'all');
        $search = is_string($request->query('q')) ? $request->query('q') : null;
        $stage = PipelineStage::tryFrom((string) $request->query('stage'));
        $picked = $request->integer('lead') ? Lead::query()->find($request->integer('lead')) : null;

        return Inertia::render('pipeline/Index', [
            'range' => $range->toArray(),
            'q' => $search,
            'stage' => $stage?->value ?? 'all',
            'counts_by_stage' => fn () => $this->live($range, $search)->groupBy('stage')->selectRaw('stage, count(*) as total')->toBase()->pluck('total', 'stage'),
            'leads' => fn () => $this->live($range, $search)
                ->when($stage, fn (Builder $q) => $q->where('stage', $stage), fn (Builder $q) => $q->where('stage', '<>', PipelineStage::Lost))
                ->with(['assignee', 'followUps' => fn ($q) => $q->where('status', 'pending')->orderBy('due_at'), 'invoices' => fn ($q) => $q->unpaid()->with('payments')->orderBy('due_on'),
                    'conversations' => fn ($q) => $q->select(['id', 'lead_id', 'last_message_at'])->orderByRaw('last_message_at is null, last_message_at desc')])
                ->orderByRaw('next_follow_up_at is null, next_follow_up_at asc')->orderByRaw('travel_date is null, travel_date asc')->orderBy('id')
                ->paginate(25)->withQueryString()->through(fn (Lead $lead) => $this->row($lead, $invoices)),
            'detail' => fn () => $picked ? $this->detail($picked, $record, $bookings) : null,
        ]);
    }

    public function move(Request $request, Lead $lead, LeadTimeline $timeline): RedirectResponse
    {
        $data = $request->validate([
            'stage' => ['required', Rule::in(['engaged', 'quoted'])],
            'amount' => ['required_if:stage,quoted', 'nullable', 'numeric', 'min:1', 'max:999999999'],
        ], ['amount.required_if' => 'Write the total you quoted.']);
        if ($lead->confirmed_at !== null || $lead->trips()->where('status', '<>', TripStatus::Cancelled)->exists()) {
            throw new UserFacing('This lead has a booking. Cancel the booking before you move the lead back.');
        }

        if ($data['stage'] === 'quoted') {
            $validUntil = agency()->today()->addDays((int) agency()->setting('itinerary.quote_valid_days'));
            $lead->fill(['status' => LeadStatus::ItinerarySent, 'quoted_amount' => $data['amount'], 'quote_valid_until' => $validUntil, 'lost_at' => null, 'lost_reason' => null])->save();
            $timeline->add($lead, 'sent', 'Quote given outside TravelSetu', agency()->money((float) $data['amount']).' in total', userId: $request->user()->id);
        } else {
            $lead->fill(['status' => $lead->missingDetails() === [] ? LeadStatus::ReadyForItinerary : LeadStatus::InfoPending, 'lost_at' => null, 'lost_reason' => null])->save();
            $timeline->add($lead, 'status', 'Back to collecting details', userId: $request->user()->id);
        }

        return $this->done("{$lead->name} moved to {$lead->stage->label()}.");
    }

    /** Open deals, trips still to run, and the lost ones for their own tab. */
    private function live(DateRange $range, ?string $search): Builder
    {
        return $range->onDate(Lead::query(), 'leads.travel_date')->search($search)
            ->where(fn (Builder $q) => $q->where('status', '<>', LeadStatus::Won)
                ->orWhereHas('trips', fn (Builder $t) => $t->whereIn('status', TripStatus::activeValues())));
    }

    private function row(Lead $lead, Invoices $invoices): array
    {
        $due = $lead->invoices->first();

        return Present::leadBrief($lead) + [
            'source' => $lead->source, 'stage' => $lead->stage->value, 'needs_human' => $lead->needs_human, 'is_open' => $lead->status->isOpen(), 'lost_reason' => $lead->lost_reason,
            'is_dormant' => $lead->status === LeadStatus::Dormant,
            'last_at' => collect([$lead->last_inbound_at, $lead->last_outbound_at])->filter()->max(), 'they_wrote_last' => $lead->last_inbound_at !== null && $lead->last_inbound_at->gt($lead->last_outbound_at ?? 0),
            'follow_up' => LeadTable::followUp($lead->followUps->first()), 'quote_valid_until' => $lead->stage === PipelineStage::Quoted ? $lead->quote_valid_until?->toDateString() : null,
            'due' => $due ? ['on' => $due->due_on?->toDateString(), 'amount' => $invoices->remaining($due), 'kind' => $due->kind] : null,
            'agent' => Present::person($lead->assignee), 'chat' => $lead->conversations->first()?->id,
        ];
    }

    private function detail(Lead $lead, LeadRecord $record, Bookings $bookings): array
    {
        $header = $record->header($lead);
        $invoice = $lead->invoices()->whereIn('status', ['draft', 'sent'])->orderBy('due_on')->orderBy('id')->first();

        return [
            'lead' => $header, 'pipeline' => $lead->stage->value, 'quote_valid_until' => $lead->quote_valid_until?->toDateString(),
            'last_at' => collect([$lead->last_inbound_at, $lead->last_outbound_at])->filter()->max(),
            'proposal' => $lead->trip === null && ! $lead->status->isClosed() ? $bookings->proposal($lead) : null,
            'invoice' => $invoice ? Present::invoice($invoice) : null,
            'messages' => Message::query()->real()->with('user')->whereIn('conversation_id', $lead->conversations()->select('id'))->latest('id')->limit(4)->get()->reverse()->map(Present::message(...))->values(),
            'chat' => $lead->conversations()->orderByRaw('last_message_at is null, last_message_at desc')->value('id'), 'lost_reasons' => LeadDesk::LOST_REASONS,
        ];
    }
}
