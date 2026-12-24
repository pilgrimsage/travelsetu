<?php

namespace App\Services\Notifications;

use App\Enums\InvoiceStatus;
use App\Enums\Page;
use App\Enums\TripStatus;
use App\Models\AiService;
use App\Models\AutomationRun;
use App\Models\Call;
use App\Models\Campaign;
use App\Models\Conversation;
use App\Models\FollowUp;
use App\Models\Integration;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\NotificationRead;
use App\Models\PlatformCampaign;
use App\Models\Review;
use App\Models\Task;
use App\Models\TeamMessage;
use App\Models\Trip;
use App\Models\User;
use App\Services\Ads\AdPlatforms;
use App\Services\Automation\Automations;
use App\Services\Leads\FollowUpLadder;
use App\Services\Messaging\Email\MailReader;
use App\Services\Payments\TcsDesk;
use App\Services\Trips\TripReadiness;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The bell. Nothing is stored except what a person has read: each notice is
 * worked out from live data, so it disappears by itself once the work is done.
 */
class NotificationCenter
{
    private const EACH = 15;

    public function __construct(private readonly TripReadiness $readiness, private readonly Automations $automations, private readonly TcsDesk $tcs) {}

    /** @return Collection<int, array{key: string, group: string, title: string, text: string, url: string, at: ?string, tone: string, read: bool}> */
    public function for(User $user): Collection
    {
        $can = fn (Page $page) => $user->accessLevel($page)->value >= 1;
        $items = collect();

        if ($can(Page::Leads)) {
            $items = $items->merge($this->leads())->merge($this->unsent())->merge($this->calls());
        }
        if ($can(Page::Inbox)) {
            $items = $items->merge($this->chats());
        }
        if ($can(Page::Payments)) {
            $items = $items->merge($this->money())->when($user->canOpen(Page::Payments, 3), fn (Collection $all) => $all->merge($this->tax()));
        }
        if ($can(Page::Bookings)) {
            $items = $items->merge($this->trips());
        }
        if ($can(Page::Feedback)) {
            $items = $items->merge($this->reviews());
        }
        if ($can(Page::TeamSpace)) {
            $items = $items->merge($this->team($user));
        }
        if ($can(Page::Marketing)) {
            $items = $items->merge($this->ads());
        }
        if ($can(Page::Settings)) {
            $items = $items->merge($this->connections());
        }
        $items = $items->merge($this->asked($user));

        $read = NotificationRead::query()->where('user_id', $user->id)->whereIn('key', $items->pluck('key'))->pluck('key')->flip();

        return $items->map(fn (array $item) => $item + ['read' => $read->has($item['key'])])
            ->sortBy([['read', 'asc'], ['at', 'desc']])->values();
    }

    /** Shown on every page, so it is worked out at most once a minute. */
    public function unreadCount(User $user): int
    {
        return (int) Cache::remember($this->cacheKey($user), 60, fn () => $this->for($user)->where('read', false)->count());
    }

    /** @param array<int, string> $keys */
    public function markRead(User $user, array $keys): void
    {
        NotificationRead::query()->insertOrIgnore(array_map(
            fn (string $key) => ['agency_id' => agency()->id, 'user_id' => $user->id, 'key' => mb_substr($key, 0, 120), 'read_at' => now()], array_values(array_unique($keys)),
        ));
        Cache::forget($this->cacheKey($user));
    }

    private function cacheKey(User $user): string
    {
        return "alerts:{$user->id}";
    }

    private function item(string $key, string $group, string $title, string $text, string $url, mixed $at, string $tone = 'normal'): array
    {
        return ['key' => $key, 'group' => $group, 'title' => $title, 'text' => $text, 'url' => $url, 'at' => $at?->toIso8601String(), 'tone' => $tone];
    }

    private function leads(): Collection
    {
        $people = Lead::query()->open()->where('needs_human', true)->latest('updated_at')->limit(self::EACH)->get()
            ->map(fn (Lead $lead) => $this->item("human-{$lead->id}-{$lead->updated_at->toDateString()}", 'Needs action', "{$lead->name} needs a person", $lead->needs_human_reason ?? 'Please take over this lead.', route('leads.show', $lead), $lead->updated_at, 'urgent'));

        $calls = FollowUp::query()->with('lead')->where('status', 'pending')->where('mode', 'manual')->where('due_at', '<=', now())->orderBy('due_at')->limit(self::EACH)->get()
            ->filter(fn (FollowUp $f) => $f->lead !== null)
            ->map(fn (FollowUp $f) => $this->item("follow-up-{$f->id}", 'Needs action', "Call {$f->lead->name}", FollowUpLadder::rung($f->rung)['label'].' is due. All automatic messages went unanswered.', route('leads.show', $f->lead), $f->due_at, 'urgent'));

        return $people->concat($calls);
    }

    /** Automatic messages of this week that found no way to the traveller. They leave the bell once the message did go out. */
    private function unsent(): Collection
    {
        return AutomationRun::query()->with('subject')->where('outcome', 'failed')->where('subject_type', '<>', (new Campaign)->getMorphClass())->where('created_at', '>', now()->subDays(7))
            ->whereNotExists(fn ($q) => $q->from('automation_runs as later')->whereColumn('later.agency_id', 'automation_runs.agency_id')->whereColumn('later.automation_id', 'automation_runs.automation_id')
                ->whereColumn('later.subject_type', 'automation_runs.subject_type')->whereColumn('later.subject_id', 'automation_runs.subject_id')->whereColumn('later.id', '>', 'automation_runs.id'))
            ->latest('id')->limit(self::EACH)->get()->filter(fn (AutomationRun $run) => $run->subject !== null)
            ->map(function (AutomationRun $run) {
                $lead = $run->subject instanceof Lead ? $run->subject->id : $run->subject->lead_id;

                return $this->item("unsent-{$run->id}", 'Needs action', 'A message could not go out', (string) $run->detail, $lead ? route('leads.show', $lead) : route('customers.show', $run->subject->customer_id), $run->created_at, 'urgent');
            });
    }

    private function chats(): Collection
    {
        return Conversation::query()->where('unread_count', '>', 0)->latest('last_message_at')->limit(self::EACH)->get()
            ->map(fn (Conversation $c) => $this->item("chat-{$c->id}-{$c->last_message_at?->getTimestamp()}", 'Needs action', "{$c->contact_name} wrote on {$c->channel->label()}", (string) $c->last_message_preview, route('inbox', ['c' => $c->id]), $c->last_message_at));
    }

    private function calls(): Collection
    {
        return Call::query()->with('lead')->whereNotNull('promise')->whereNull('promise_kept_at')->whereNotNull('lead_id')
            ->where(fn ($q) => $q->whereNull('next_step_at')->orWhere('next_step_at', '<=', now()->addDay()))->latest('started_at')->limit(self::EACH)->get()
            ->map(fn (Call $call) => $this->item("promise-{$call->id}", 'Promised on a call', "Promise to {$call->lead->name}", $call->promise, route('calls.show', $call), $call->next_step_at ?? $call->started_at));
    }

    private function money(): Collection
    {
        $overdue = Invoice::query()->with('customer')->where('status', InvoiceStatus::Sent)->where('due_on', '<', agency()->today())->orderBy('due_on')->limit(self::EACH)->get()
            ->map(fn (Invoice $i) => $this->item("overdue-{$i->id}", 'Money', "{$i->number} is overdue", agency()->money($i->amount, $i->currency)." from {$i->customer?->name}, due ".$i->due_on->format('j M'), route('payments.show', $i->trip_id), $i->due_on, 'urgent'));

        $paid = Invoice::query()->with('customer')->where('status', InvoiceStatus::Paid)->where('paid_at', '>', now()->subDays(2))->latest('paid_at')->limit(self::EACH)->get()
            ->map(fn (Invoice $i) => $this->item("paid-{$i->id}", 'Money', agency()->money($i->amount, $i->currency).' received', "{$i->customer?->name} paid {$i->number}.", route('payments.show', $i->trip_id), $i->paid_at, 'good'));

        return $overdue->concat($paid);
    }

    /** TCS is not the agency's money. In the first days of a month last month's has to go to the government. */
    private function tax(): Collection
    {
        $due = $this->tcs->toPayNow();

        return collect($due === null ? [] : [$this->item("tcs-{$due['from']->format('Y-m')}", 'Money', 'Pay the TCS of '.$due['from']->format('F').' by '.$due['pay_by']->format('j M'), agency()->money($due['amount']).' was collected for the government. The list is under Money received.',
            route('payments.index', ['view' => 'received', 'range' => 'custom', 'from' => $due['from']->toDateString(), 'to' => $due['to']->toDateString()]), agency()->localTime($due['to']->addDay()->toDateString()), 'urgent')]);
    }

    private function trips(): Collection
    {
        $items = collect();
        $today = agency()->today();

        if ($this->automations->isOn('supplier_alert')) {
            $days = (int) $this->automations->config('supplier_alert', 'days', 21);
            Trip::query()->with(['items', 'customer'])->whereIn('status', [TripStatus::Preparing, TripStatus::Ready])->whereBetween('starts_on', [$today, $today->addDays($days)])->orderBy('starts_on')->limit(self::EACH)->get()
                ->each(function (Trip $trip) use ($items) {
                    $open = $trip->items->whereIn('status', ['pending', 'requested']);
                    $open->isNotEmpty() && $items->push($this->item("supplier-{$trip->id}-{$open->count()}", 'Trips', "{$trip->customer->name}: {$open->count()} not booked yet", $open->pluck('name')->take(3)->implode(', ').'. Leaves '.$trip->starts_on->format('j M').'.', route('bookings.show', $trip), $trip->starts_on, 'urgent'));
                });
        }
        if ($this->automations->isOn('pack_approval')) {
            $days = (int) $this->automations->config('pack_approval', 'days', 3);
            Trip::query()->with('customer')->whereIn('status', [TripStatus::Preparing, TripStatus::Ready])->whereNull('pack_approved_at')->whereBetween('starts_on', [$today, $today->addDays($days)])->limit(self::EACH)->get()
                ->each(fn (Trip $trip) => $items->push($this->item("pack-{$trip->id}", 'Trips', "Approve the pack for {$trip->customer->name}", "{$trip->title} leaves ".$trip->starts_on->format('j M').'.', route('documents.show', $trip), $trip->starts_on, 'urgent')));
        }

        return $items;
    }

    private function reviews(): Collection
    {
        return Review::query()->submitted()->with('customer')->where('submitted_at', '>', now()->subDays(14))->where('reply_status', '<>', 'approved')->latest('submitted_at')->limit(self::EACH)->get()
            ->map(fn (Review $r) => $this->item("review-{$r->id}", 'Feedback', $r->is_private ? "Private feedback from {$r->customer?->name}" : "{$r->customer?->name} left {$r->rating} stars", mb_substr((string) $r->body, 0, 140), route('feedback'), $r->submitted_at, $r->rating < 3 ? 'urgent' : 'normal'));
    }

    /** What the rules did with the ads this week, and ads that do not show. */
    private function ads(): Collection
    {
        $done = AutomationRun::query()->with('subject')->where('subject_type', (new Campaign)->getMorphClass())->whereIn('outcome', ['done', 'failed'])->where('created_at', '>', now()->subDays(7))->latest('id')->limit(self::EACH)->get()
            ->filter(fn (AutomationRun $run) => $run->subject !== null)
            ->map(fn (AutomationRun $run) => $this->item("ad-rule-{$run->id}", 'Ads', $run->outcome === 'failed' ? "A rule could not change {$run->subject->name}" : "A rule looked after {$run->subject->name}", (string) $run->detail, route('marketing.show', $run->subject), $run->created_at, $run->outcome === 'failed' ? 'urgent' : 'normal'));
        $stuck = PlatformCampaign::query()->with('campaign')->whereIn('status', ['refused', 'stopped', 'failed'])->whereHas('campaign', fn ($q) => $q->whereNull('deleted_at')->where('status', '<>', 'completed'))->latest('updated_at')->limit(self::EACH)->get()
            ->map(fn (PlatformCampaign $copy) => $this->item("ad-{$copy->id}-{$copy->status}-{$copy->updated_at->toDateString()}", 'Ads', "{$copy->campaign->name} does not show on {$copy->place()}", (string) ($copy->note ?? 'Open it to see why.'), route('marketing.show', $copy->campaign), $copy->updated_at, 'urgent'));

        return $done->concat($stuck);
    }

    /** What a rule of the agency asked this person to do. */
    private function asked(User $user): Collection
    {
        return Task::query()->pending()->where('assigned_to', $user->id)->where('kind', 'rule')->latest('id')->limit(self::EACH)->get()
            ->map(fn (Task $task) => $this->item("task-{$task->id}", 'Needs action', $task->title, (string) $task->note, match (true) {
                $task->lead_id !== null => route('leads.show', $task->lead_id),
                $task->campaign_id !== null => route('marketing.show', $task->campaign_id),
                default => route('team-space'),
            }, $task->created_at));
    }

    /** Keys that stopped working. Until they are renewed, messages, payments and ads stand still. */
    private function connections(): Collection
    {
        $channels = Integration::query()->where('status', 'error')->orWhere('last_error', 'like', MailReader::PROBLEM.'%')->orWhere(fn ($q) => $q->whereIn('provider', array_keys(AdPlatforms::MANAGERS))->where('status', '<>', 'disconnected')->whereNotNull('last_error'))->get()
            ->map(function (Integration $i) {
                $isAds = isset(AdPlatforms::MANAGERS[$i->provider]);
                $title = match (true) {
                    $i->status === 'error' => "{$i->definition()['name']} stopped working",
                    $isAds => "{$i->definition()['name']} needs a look",
                    default => 'Answers by email are not coming in',
                };

                return $this->item("connection-{$i->id}-{$i->updated_at->toDateString()}", 'Needs action', $title, Str::after((string) $i->last_error, MailReader::PROBLEM.' '), route('settings.show', $isAds ? 'marketing' : 'connections'), $i->checked_at, 'urgent');
            });
        $ai = AiService::query()->whereNotNull('last_error')->get()
            ->map(fn (AiService $s) => $this->item("ai-{$s->id}-{$s->updated_at->toDateString()}", 'Needs action', "{$s->label} stopped working", 'New messages wait for a person. '.$s->last_error, route('settings.show', 'ai'), $s->checked_at, 'urgent'));

        return $channels->concat($ai);
    }

    private function team(User $user): Collection
    {
        return TeamMessage::query()->with(['user', 'channel'])->where('user_id', '<>', $user->id)->where('created_at', '>', now()->subDays(7))
            ->whereJsonContains('mentions', $user->id)->latest()->limit(self::EACH)->get()
            ->map(fn (TeamMessage $m) => $this->item("mention-{$m->id}", 'Team', "{$m->user?->name} mentioned you", mb_substr($m->body, 0, 140), route('team-space', ['channel' => $m->team_channel_id]), $m->created_at, $m->tag === 'urgent' ? 'urgent' : 'normal'));
    }
}
