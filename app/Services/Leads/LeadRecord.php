<?php

namespace App\Services\Leads;

use App\Enums\Page;
use App\Enums\TripStatus;
use App\Http\Present;
use App\Models\Automation;
use App\Models\Call;
use App\Models\Conversation;
use App\Models\Invoice;
use App\Models\Itinerary;
use App\Models\ItineraryTemplate;
use App\Models\ItineraryVersion;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\LeadTransfer;
use App\Models\Message;
use App\Models\Note;
use App\Models\Payment;
use App\Models\Referral;
use App\Models\Review;
use App\Models\Task;
use App\Models\Trip;
use App\Models\User;
use App\Services\Calls\CallDesk;
use App\Services\Itineraries\ItineraryBuilder;
use App\Services\Payments\Bookings;
use App\Services\Payments\Ledger;
use App\Services\Trips\TripReadiness;

/** Everything the lead page shows. Each tab loads only its own part. */
class LeadRecord
{
    public const TABS = ['overview', 'inbox', 'itineraries', 'bookings', 'documents', 'payments', 'calendar', 'calls', 'feedback', 'timeline', 'notes'];

    /** Tabs that show another page's data need rights on that page too. */
    private const NEEDS = [
        'inbox' => Page::Inbox, 'itineraries' => Page::Itineraries, 'bookings' => Page::Bookings, 'documents' => Page::Documents, 'payments' => Page::Payments,
        'calendar' => Page::Calendar, 'calls' => Page::Calls, 'feedback' => Page::Feedback,
    ];

    public function __construct(
        private readonly LeadIntake $intake,
        private readonly LeadJourney $journey,
        private readonly LeadScore $score,
        private readonly LeadStory $story,
        private readonly Funnel $funnel,
        private readonly Bookings $bookings,
        private readonly Ledger $ledger,
        private readonly TripReadiness $readiness,
        private readonly ItineraryBuilder $itineraries,
    ) {}

    public function header(Lead $lead): array
    {
        $lead->loadMissing(['assignee', 'customer', 'campaign', 'trip' => fn ($q) => $q->with([...TripReadiness::WITH, 'review'])]);
        $trip = $lead->trip;

        return $lead->only([
            'id', 'ref', 'name', 'phone', 'email', 'handle', 'language', 'source', 'destination', 'date_flexibility', 'nights', 'adults', 'children', 'trip_type', 'hotel_category', 'pickup', 'drop_off',
            'budget_per_person', 'requests', 'package_name', 'labels', 'lost_reason', 'score', 'temperature', 'quoted_amount', 'booked_amount', 'next_action', 'needs_human', 'needs_human_reason',
            'created_at', 'lost_at', 'confirmed_at', 'won_at', 'last_inbound_at', 'last_outbound_at',
        ]) + [
            'channel' => $lead->channel->value, 'status' => $lead->status->value, 'is_open' => $lead->status->isOpen(), 'is_closed' => $lead->status->isClosed(),
            'travel_date' => $lead->travel_date?->toDateString(), 'quote_valid_until' => $lead->quote_valid_until?->toDateString(), 'people' => $lead->people(), 'value' => $lead->value(),
            'days_open' => (int) $lead->created_at->diffInDays($lead->won_at ?? $lead->lost_at ?? now()), 'first_reply_minutes' => $lead->firstReplyMinutes(),
            'suggestion' => $this->intake->suggestion($lead), 'missing' => array_values($lead->missingDetails()),
            'stage' => $this->journey->position($lead, $trip), 'steps' => $this->journey->steps($lead, $trip), 'gates' => $this->journey->gates($lead, $trip), 'parts' => $this->score->parts($lead),
            'follow_up' => LeadTable::followUp($lead->followUps()->where('status', 'pending')->orderBy('due_at')->first()),
            'agent' => Present::person($lead->assignee), 'automation' => ['paused' => $lead->automationPaused(), 'reason' => $lead->automation['reason'] ?? null, 'off' => $lead->automation['off'] ?? [], 'channels_off' => $lead->automation['channels_off'] ?? []],
            'campaign' => $lead->campaign?->only(['id', 'name', 'platform']),
            'customer' => $lead->customer ? $lead->customer->only(['id', 'name', 'company']) + ['trips' => $lead->customer->trips()->booked()->count(), 'spent' => (float) $lead->customer->payments()->sum('amount')] : null,
            'trip' => $trip ? Present::trip($trip) : null,
        ];
    }

    /** Small numbers on the tabs. */
    public function counts(Lead $lead): array
    {
        return [
            'inbox' => (int) $lead->conversations()->sum('unread_count'),
            'itineraries' => $lead->itineraries()->count(),
            'bookings' => $lead->trips()->count(),
            'payments' => $lead->invoices()->unpaid()->count(),
            'calendar' => $lead->appointments()->holding()->where('ends_at', '>', now())->count() + $lead->tasks()->pending()->where('kind', '<>', 'personal')->count(),
            'calls' => $lead->calls()->count(),
            'notes' => $lead->noteList()->count(),
        ];
    }

    public function options(Lead $lead): array
    {
        $open = Lead::query()->open()->whereNotNull('assigned_to')->groupBy('assigned_to')->selectRaw('assigned_to, count(*) as total')->pluck('total', 'assigned_to');

        return [
            'team' => User::query()->with('role')->where('is_active', true)->orderBy('name')->get()->map(fn (User $user) => Present::person($user) + [
                'role' => $user->role?->name, 'speciality' => $user->speciality, 'open' => (int) ($open[$user->id] ?? 0), 'is_owner_of_lead' => $user->id === $lead->assigned_to,
            ])->all(),
            'pauseReasons' => LeadDesk::PAUSE_REASONS,
            'automations' => Automation::query()->where('area', 'crm')->orderBy('sort')->get()->map(fn (Automation $a) => ['key' => $a->key, 'when' => $a->words('when'), 'then' => $a->words('then'), 'enabled' => $a->enabled])->all(),
            'aims' => CallDesk::AIMS,
        ];
    }

    public function tab(Lead $lead, string $tab, User $user): array
    {
        $needs = self::NEEDS[$tab] ?? null;
        if ($needs !== null && $user->accessLevel($needs)->value < 1) {
            return ['locked' => true];
        }

        return match ($tab) {
            'inbox' => $this->inbox($lead),
            'itineraries' => $this->quotes($lead),
            'bookings' => $this->bookingTab($lead),
            'documents' => $this->documents($lead),
            'payments' => $this->payments($lead),
            'calendar' => $this->calendar($lead, $user),
            'calls' => $this->calls($lead),
            'feedback' => $this->feedback($lead),
            'timeline' => $this->timeline($lead),
            'notes' => $this->notes($lead, $user),
            default => $this->overview($lead),
        };
    }

    private function overview(Lead $lead): array
    {
        $trip = $lead->trip;
        $quote = $this->versions($lead)->first();

        return [
            'summary' => $this->story->summary($lead),
            'next' => $this->story->next($lead),
            'events' => $lead->events()->with(['user', 'locker'])->latest('happened_at')->latest('id')->limit(6)->get()->map(Present::event(...))->all(),
            'quote' => $quote ? Present::version($quote) : null,
            'money' => $trip ? $this->ledger->summary($trip) : null,
            'readiness' => $trip && $trip->status !== TripStatus::Cancelled ? array_intersect_key($this->readiness->for($trip), array_flip(['received', 'total', 'percent', 'state'])) : null,
            'transfers' => $lead->transfers()->with(['from', 'to', 'author'])->latest()->limit(5)->get()->map(fn (LeadTransfer $t) => [
                'id' => $t->id, 'from' => $t->from?->name, 'to' => $t->to?->name, 'by' => $t->author?->name, 'reason' => $t->reason, 'stage' => $t->stage, 'summary' => $t->handover['summary'] ?? null, 'next' => $t->handover['next'] ?? null, 'at' => $t->created_at,
            ])->all(),
            'others' => Lead::query()->where('customer_id', $lead->customer_id)->whereKeyNot($lead->id)->whereNotNull('customer_id')->latest()->limit(5)->get()->map(Present::leadBrief(...))->all(),
        ];
    }

    private function inbox(Lead $lead): array
    {
        $chats = $lead->conversations()->orderByRaw('last_message_at is null, last_message_at desc')->get();
        $messages = Message::query()->with('user')->whereIn('conversation_id', $chats->modelKeys())->latest('id')->limit(60)->get()->sortBy(fn (Message $m) => ($m->sent_at ?? $m->created_at)->getTimestamp())->values();

        return ['conversations' => $chats->map(fn (Conversation $c) => Present::conversation($c))->all(), 'messages' => $messages->map(Present::message(...))->all()];
    }

    private function versions(Lead $lead)
    {
        return ItineraryVersion::query()->with('itinerary')->whereIn('itinerary_id', Itinerary::query()->where('lead_id', $lead->id)->select('id'))->latest('id')->get();
    }

    private function quotes(Lead $lead): array
    {
        return [
            'versions' => $this->versions($lead)->map(Present::version(...))->all(),
            'best' => $this->itineraries->templateFor($lead)?->id,
            'templates' => ItineraryTemplate::query()->orderByDesc('is_favourite')->orderBy('name')->limit(300)->get(['id', 'name', 'nickname', 'kind', 'destination', 'nights', 'hotel_category'])
                ->map(fn (ItineraryTemplate $t) => $t->only(['id', 'kind', 'destination', 'nights', 'hotel_category']) + ['name' => $t->nickname ?: $t->name])->all(),
        ];
    }

    private function bookingTab(Lead $lead): array
    {
        $trips = $lead->trips()->with('items')->latest('id')->get();

        return [
            'trips' => $trips->map(fn (Trip $trip) => Present::trip($trip) + [
                'items' => $trip->items->where('status', '<>', 'cancelled')->sortBy('sort')->values()->map->only(['id', 'kind', 'name', 'vendor', 'reference', 'status', 'cost', 'sell'])->all(),
                'wants' => $trip->wants, 'requests' => $trip->requests, 'cancel_reason' => $trip->cancel_reason,
            ])->all(),
            'proposal' => $this->canConfirm($lead) ? $this->bookings->proposal($lead) : null,
        ];
    }

    private function canConfirm(Lead $lead): bool
    {
        return $lead->status->isOpen() && $lead->trips()->where('status', '<>', TripStatus::Cancelled)->doesntExist();
    }

    private function documents(Lead $lead): array
    {
        $trip = $lead->trip;
        if ($trip === null || $trip->status === TripStatus::Cancelled) {
            return ['trip' => null];
        }

        return ['trip' => Present::trip($trip), 'readiness' => $this->readiness->for($trip), 'due_on' => $trip->starts_on->subDays(15)->toDateString()];
    }

    private function payments(Lead $lead): array
    {
        $trip = $lead->trip;

        return [
            'summary' => $trip ? $this->ledger->summary($trip) : null,
            'invoices' => $lead->invoices()->orderBy('id')->get()->map(fn (Invoice $i) => Present::invoice($i))->all(),
            'payments' => Payment::query()->with(['invoice', 'recorder'])->whereIn('invoice_id', $lead->invoices()->select('id'))->orderByDesc('paid_at')->get()->map(Present::payment(...))->all(),
            'proposal' => $this->canConfirm($lead) ? $this->bookings->proposal($lead) : null,
        ];
    }

    private function calendar(Lead $lead, User $user): array
    {
        return [
            'appointments' => $lead->appointments()->with(['lead', 'customer', 'host'])->orderByDesc('starts_at')->limit(30)->get()->map(Present::appointment(...))->all(),
            'tasks' => $lead->tasks()->visibleTo($user)->with(['assignee', 'lead', 'trip'])->orderByRaw('done_at is not null, due_at is null, due_at asc')->limit(50)->get()->map(Present::task(...))->all(),
            'follow_ups' => $lead->followUps()->orderByDesc('due_at')->limit(12)->get()->map(fn ($f) => [
                'id' => $f->id, 'label' => FollowUpLadder::rung($f->rung)['label'], 'mode' => $f->mode, 'status' => $f->status, 'reason' => $f->reason, 'at' => $f->due_at, 'done_at' => $f->completed_at,
            ])->all(),
        ];
    }

    private function calls(Lead $lead): array
    {
        return [
            'calls' => $lead->calls()->with('user')->orderByRaw('coalesce(started_at, scheduled_for) desc')->limit(50)->get()->map(fn (Call $c) => Present::call($c))->all(),
            'busy' => $lead->plan?->busy_from ? [substr($lead->plan->busy_from, 0, 5), substr($lead->plan->busy_to, 0, 5)] : null,
        ];
    }

    private function feedback(Lead $lead): array
    {
        $trips = $lead->trips()->pluck('id');

        return [
            'reviews' => Review::query()->whereIn('trip_id', $trips)->latest('id')->get()->map(Present::review(...))->all(),
            'referrals' => $lead->customer_id ? Referral::query()->with('lead:id,name,ref')->where('customer_id', $lead->customer_id)->latest('id')->get()->map(fn (Referral $r) => $r->only(['id', 'name', 'status', 'created_at']) + ['lead' => $r->lead?->only(['id', 'name', 'ref'])])->all() : [],
            'can_ask' => $lead->trip?->status === TripStatus::Completed,
        ];
    }

    private function timeline(Lead $lead): array
    {
        $events = $lead->events()->with(['user', 'locker'])->orderByDesc('happened_at')->orderByDesc('id')->limit(400)->get();

        return [
            'summary' => $this->story->summary($lead),
            'next' => $this->story->next($lead),
            'events' => $events->map(Present::event(...))->all(),
            'agreed' => $events->where('is_agreed', true)->count(),
            'open' => $events->whereNull('locked_at')->count(),
            'locked' => $events->whereNotNull('locked_at')->count(),
            'last_lock' => $events->max(fn (LeadEvent $e) => $e->locked_at),
        ];
    }

    private function notes(Lead $lead, User $user): array
    {
        $plan = $this->funnel->planFor($lead, $lead->trip);

        return [
            'plan' => [
                'lanes' => $plan->lanes, 'names' => Funnel::LANES, 'rules' => $plan->rules ?? [], 'is_own' => $plan->exists,
                'busy_from' => $plan->busy_from ? substr($plan->busy_from, 0, 5) : null, 'busy_to' => $plan->busy_to ? substr($plan->busy_to, 0, 5) : null,
                'active' => $this->funnel->activeLane($lead, $lead->trip), 'people' => (object) $this->funnel->assigneeNames($plan),
            ],
            'notes' => $lead->noteList()->with('user')->latest('is_pinned')->latest()->get()->map(fn (Note $n) => Present::note($n))->all(),
            'tasks' => $lead->tasks()->visibleTo($user)->with(['assignee', 'lead', 'trip'])->orderByRaw('done_at is not null, due_at is null, due_at asc')->limit(50)->get()->map(fn (Task $t) => Present::task($t))->all(),
        ];
    }
}
