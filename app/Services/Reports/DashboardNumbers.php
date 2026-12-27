<?php

namespace App\Services\Reports;

use App\Enums\TripStatus;
use App\Models\AiService;
use App\Models\Automation;
use App\Models\Call;
use App\Models\Conversation;
use App\Models\FollowUp;
use App\Models\Integration;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\PriceItem;
use App\Models\Referral;
use App\Models\Review;
use App\Models\Trip;
use App\Models\TripItem;
use App\Models\User;
use App\Support\DateRange;
use App\Support\Sql;
use Illuminate\Support\Facades\DB;

/**
 * Everything on the Dashboard, counted from the same rows the other pages use.
 */
class DashboardNumbers
{
    public function __construct(private readonly ReportBuilder $reports, private readonly SpendSheet $spend) {}

    /** The six first-day jobs. Each one ticks itself once it is really done. */
    public function onboarding(): array
    {
        $connected = Integration::query()->whereIn('status', ['connected', 'sandbox'])->pluck('provider');
        $steps = [
            ['key' => 'whatsapp', 'title' => 'Connect WhatsApp', 'text' => 'So AI can answer your enquiries', 'tab' => 'connections', 'done' => $connected->contains('whatsapp')],
            ['key' => 'ai', 'title' => 'Add your AI key', 'text' => 'You pay the provider directly', 'tab' => 'ai', 'done' => AiService::query()->where('key', 'chat')->whereNotNull('api_key')->exists()],
            ['key' => 'pricing', 'title' => 'Fill the price list', 'text' => 'AI only quotes approved prices', 'tab' => 'pricing', 'done' => PriceItem::query()->where('status', 'approved')->exists()],
            ['key' => 'hours', 'title' => 'Set working hours', 'text' => 'So AI offers real call slots', 'tab' => 'booking', 'done' => isset(agency()->settings['booking'])],
            ['key' => 'ads', 'title' => 'Connect ad accounts', 'text' => 'Leads arrive with their campaign', 'tab' => 'marketing', 'done' => $connected->intersect(['meta_ads', 'google_ads'])->isNotEmpty()],
            ['key' => 'team', 'title' => 'Invite your team', 'text' => 'Share leads between people', 'tab' => 'team', 'done' => User::query()->where('is_active', true)->count() > 1],
        ];
        $done = count(array_filter($steps, fn (array $step) => $step['done']));

        return ['steps' => $steps, 'done' => $done, 'percent' => (int) round($done / count($steps) * 100)];
    }

    /** Twelve steps from ad to feedback, with how many are waiting at each. */
    public function journey(): array
    {
        $today = agency()->today();
        $leads = Lead::query()->open()->toBase()->selectRaw(
            "count(case when campaign_id is not null and first_replied_at is null then 1 end) as ads,
             count(case when stage = 'new' then 1 end) as enquiry,
             count(case when stage = 'engaged' then 1 end) as reply,
             count(case when stage = 'quoted' then 1 end) as quote",
        )->first();
        $trips = Trip::query()->toBase()->selectRaw(
            "count(case when status = 'awaiting_advance' then 1 end) as advance,
             count(case when status in ('preparing', 'ready') and not exists (select 1 from papers p where p.trip_id = trips.id and p.kind = 'voucher' and p.voided_at is null) then 1 end) as voucher,
             count(case when status = 'preparing' and itinerary_signed_at is null then 1 end) as records,
             count(case when status = 'preparing' and exists (select 1 from trip_items i where i.trip_id = trips.id and i.status in ('pending', 'requested')) then 1 end) as suppliers,
             count(case when status in ('preparing', 'ready') and pack_sent_at is null then 1 end) as documents,
             count(case when status = 'travelling' then 1 end) as travel",
        )->first();
        $balance = Invoice::query()->unpaid()->where('kind', 'balance')->whereHas('trip', fn ($q) => $q->active())->count();
        $feedback = Review::query()->whereNull('submitted_at')->whereNotNull('requested_at')->count();

        return [
            ['key' => 'ads', 'title' => 'Ads', 'text' => 'New from ads', 'waiting' => (int) $leads->ads, 'route' => 'marketing.index', 'page' => 'marketing'],
            ['key' => 'enquiry', 'title' => 'Enquiry', 'text' => 'Not answered yet', 'waiting' => (int) $leads->enquiry, 'route' => 'leads.index', 'page' => 'leads'],
            ['key' => 'reply', 'title' => 'Reply', 'text' => 'Details being collected', 'waiting' => (int) $leads->reply, 'route' => 'inbox', 'page' => 'inbox'],
            ['key' => 'quote', 'title' => 'Quote', 'text' => 'Quote sent', 'waiting' => (int) $leads->quote, 'route' => 'pipeline', 'page' => 'pipeline'],
            ['key' => 'advance', 'title' => 'Advance', 'text' => 'Waiting for payment', 'waiting' => (int) $trips->advance, 'route' => 'payments.index', 'page' => 'payments'],
            ['key' => 'voucher', 'title' => 'Voucher', 'text' => 'Voucher not made', 'waiting' => (int) $trips->voucher, 'route' => 'documents.index', 'page' => 'documents'],
            ['key' => 'records', 'title' => 'Records', 'text' => 'Plan not signed', 'waiting' => (int) $trips->records, 'route' => 'bookings.index', 'page' => 'bookings'],
            ['key' => 'balance', 'title' => 'Balance', 'text' => 'Balance to collect', 'waiting' => $balance, 'route' => 'payments.index', 'page' => 'payments'],
            ['key' => 'suppliers', 'title' => 'Suppliers', 'text' => 'Not all booked', 'waiting' => (int) $trips->suppliers, 'route' => 'bookings.index', 'page' => 'bookings'],
            ['key' => 'documents', 'title' => 'Documents', 'text' => 'Pack not sent', 'waiting' => (int) $trips->documents, 'route' => 'documents.index', 'page' => 'documents'],
            ['key' => 'travel', 'title' => 'Travel', 'text' => 'On tour now', 'waiting' => (int) $trips->travel, 'route' => 'bookings.index', 'page' => 'bookings'],
            ['key' => 'feedback', 'title' => 'Feedback', 'text' => 'Review asked', 'waiting' => $feedback, 'route' => 'feedback', 'page' => 'feedback'],
        ];
    }

    public function cards(DateRange $range): array
    {
        $chats = $range->onTime(Conversation::query(), 'created_at')->count();
        $byAi = $range->onTime(Conversation::query(), 'created_at')->whereHas('messages', fn ($q) => $q->where('author', 'ai')->where('direction', 'out')->where('status', '<>', 'draft'))->count();
        $leads = $range->onTime(Lead::query(), 'created_at')->toBase()->selectRaw("count(*) as total, count(case when status = 'won' then 1 end) as won, ".Sql::replyMinutes().' as minutes')->first();
        $paid = $range->onTime(Payment::query(), 'paid_at')->toBase()->selectRaw('coalesce(sum(amount), 0) as amount, count(*) as total')->first();
        $reviews = Review::query()->submitted()->toBase()->selectRaw('avg(rating) as average, count(*) as total')->first();

        $followUps = FollowUp::query()->where('status', 'pending')->where('due_at', '<=', now()->addWeek())->whereHas('lead', fn ($q) => $q->open());
        $next = (clone $followUps)->with('lead:id,name')->orderBy('due_at')->first();
        $soon = agency()->today()->addDays(45)->toDateString();
        $balances = Invoice::query()->unpaid()->where('due_on', '<=', $soon)->whereHas('trip', fn ($q) => $q->whereNotIn('status', [TripStatus::Cancelled->value, TripStatus::Completed->value]))->count();
        $gaps = TripItem::query()->whereIn('status', ['pending', 'requested'])->whereHas('trip', fn ($q) => $q->active())->count();

        return [
            'ai' => ['percent' => $chats ? (int) round($byAi / $chats * 100) : 0, 'handled' => $byAi, 'total' => $chats],
            'conversion' => ['percent' => $leads->total ? (int) round($leads->won / $leads->total * 100) : 0, 'won' => (int) $leads->won, 'total' => (int) $leads->total],
            'first_reply_minutes' => $leads->minutes === null ? null : (int) round((float) $leads->minutes),
            'received' => ['amount' => (float) $paid->amount, 'count' => (int) $paid->total],
            'follow_ups' => ['count' => $followUps->count(), 'next' => $next ? ['name' => $next->lead->name, 'at' => $next->due_at] : null],
            'attention' => ['total' => $gaps + $balances, 'gaps' => $gaps, 'balances' => $balances],
            'rating' => ['average' => $reviews->average === null ? null : round((float) $reviews->average, 1), 'reviews' => (int) $reviews->total, 'referrals' => Referral::query()->whereIn('status', ['received', 'booked'])->count()],
        ];
    }

    public function calls(DateRange $range): array
    {
        $row = $range->onTime(Call::query()->where('status', 'done'), 'started_at')->toBase()->selectRaw(
            "count(*) as total, count(case when calls.by = 'ai' then 1 end) as ai, count(case when calls.by = 'human' then 1 end) as human,
             count(case when stage in ('nudge', 'follow_up', 'ai_call') then 1 end) as chasing, count(case when stage in ('after_booking', 'remarketing') then 1 end) as after",
        )->first();

        return array_map('intval', (array) $row);
    }

    public function spend(DateRange $range): array
    {
        $sheet = $this->spend->build($range);
        $leads = array_sum(array_column($sheet['ads'], 'leads'));

        return ['ai' => $sheet['ai_total'], 'ads' => $sheet['ads_total'], 'total' => $sheet['total'], 'per_booking' => $sheet['cost_per_booking'], 'leads' => $leads, 'per_lead' => $leads ? round($sheet['ads_total'] / $leads) : null];
    }

    public function weekly(): array
    {
        return $this->reports->weekly(8);
    }

    public function sources(DateRange $range): array
    {
        return $this->reports->sources($range, []);
    }

    public function recent(int $limit = 8): array
    {
        return Lead::query()->with('assignee:id,name')->latest('id')->limit($limit)->get()->map(fn (Lead $lead) => [
            'id' => $lead->id, 'name' => $lead->name, 'source' => $lead->source, 'channel' => $lead->channel->value, 'destination' => $lead->destination, 'nights' => $lead->nights,
            'travel_date' => $lead->travel_date?->toDateString(), 'people' => $lead->people(), 'status' => $lead->status->value, 'status_label' => $lead->status->label(), 'value' => $lead->value(),
            'agent' => $lead->assignee?->name, 'created_at' => $lead->created_at,
        ])->all();
    }

    /** What the automations did this week, so people can see they work. */
    public function automationRuns(): array
    {
        $runs = DB::table('automation_runs')->where('agency_id', agency()->id)->where('created_at', '>', now()->subWeek())->groupBy('automation_id')->selectRaw('automation_id, count(*) as n')->pluck('n', 'automation_id');

        return Automation::query()->whereIn('id', $runs->keys())->get()->map(fn (Automation $a) => ['key' => $a->key, 'text' => $a->words('then'), 'count' => (int) $runs[$a->id]])->sortByDesc('count')->values()->take(5)->all();
    }
}
