<?php

namespace App\Http\Controllers\App;

use App\Enums\Page;
use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Http\Requests\CampaignRequest;
use App\Jobs\SyncAds;
use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\CampaignStat;
use App\Models\Integration;
use App\Models\ItineraryTemplate;
use App\Models\Lead;
use App\Models\PlatformCampaign;
use App\Services\Activity;
use App\Services\Ads\AdDesk;
use App\Services\Ads\AdLeads;
use App\Services\Ads\AdPlatforms;
use App\Services\Ads\LaunchCheck;
use App\Services\Ads\LeadForm;
use App\Services\Ai\WritingDesk;
use App\Services\Automation\OwnRules;
use App\Services\Marketing\AdRules;
use App\Services\Marketing\Audiences;
use App\Services\Marketing\CampaignNumbers;
use App\Support\DateRange;
use App\Support\Download;
use App\Support\Images;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

class MarketingController extends Controller
{
    public function __construct(
        private readonly CampaignNumbers $numbers,
        private readonly AdRules $rules,
        private readonly AdDesk $desk,
        private readonly AdPlatforms $ads,
        private readonly LaunchCheck $check,
    ) {}

    public function index(Request $request, OwnRules $own): Response
    {
        $range = DateRange::fromRequest($request, 'all');
        $platform = array_key_exists((string) $request->query('platform'), AdPlatforms::NAMES) ? $request->query('platform') : null;
        $view = $request->query('view') === 'rules' ? 'rules' : 'campaigns';
        $campaigns = Campaign::query()->with('platforms')->orderByRaw("case status when 'active' then 0 when 'paused' then 1 when 'draft' then 2 when 'completed' then 3 else 99 end")->latest('id')->get();
        $numbers = $this->numbers->byCampaign($range);
        $shown = $platform ? $campaigns->where('platform', $platform)->values() : $campaigns;
        $total = $this->numbers->total($shown->map(fn (Campaign $c) => $numbers[$c->id] ?? $this->numbers->empty()));

        return Inertia::render('marketing/Index', [
            'view' => $view, 'platform' => $platform, 'range' => $range->toArray(), 'dearLead' => $this->rules->dearLead(), 'accounts' => $this->accounts(),
            'platforms' => $campaigns->pluck('platform')->unique()->values()->map(fn (string $key) => ['key' => $key, 'label' => AdPlatforms::NAMES[$key] ?? ucfirst($key)]),
            'total' => $total + ['paid' => $shown->filter(fn (Campaign $c) => ($numbers[$c->id]['spend'] ?? 0) > 0)->count()],
            'campaigns' => $shown->map(fn (Campaign $c) => $this->row($c) + ($numbers[$c->id] ?? $this->numbers->empty()))->values(),
            'byPlatform' => fn () => $campaigns->groupBy('platform')->map(fn (Collection $group, string $key) => ['key' => $key, 'label' => AdPlatforms::NAMES[$key] ?? ucfirst($key)]
                + $this->numbers->total($group->map(fn (Campaign $c) => $numbers[$c->id] ?? $this->numbers->empty())))->sortByDesc('leads')->values(),
            'insights' => fn () => $this->numbers->insights($shown, $numbers, $total),
            'activity' => fn () => $this->activity($shown),
            'sources' => fn () => $view === 'rules' ? $this->numbers->bySource($range) : [],
            'rules' => fn () => $view === 'rules' ? $this->rules->switches()->map(Present::automation(...)) : [],
            'own' => fn () => $view === 'rules' ? $own->page($request->user()) : null,
        ]);
    }

    public function export(Request $request): FileResponse
    {
        $range = DateRange::fromRequest($request, 'all');
        $numbers = $this->numbers->byCampaign($range);
        $rows = Campaign::query()->latest('id')->get()->map(function (Campaign $c) use ($numbers) {
            $n = $numbers[$c->id] ?? $this->numbers->empty();

            return [$c->name, AdPlatforms::NAMES[$c->platform] ?? $c->platform, ucfirst($c->status), $c->starts_on?->toDateString(), $c->ends_on?->toDateString(), $n['spend'], $n['impressions'], $n['clicks'], $n['leads'], $n['replied'], $n['quoted'], $n['bookings'], $n['revenue'], $n['cost_per_lead'], $n['return']];
        })->all();
        $header = ['Campaign', 'Platform', 'Status', 'Started', 'Ends', 'Spent', 'Seen', 'Clicks', 'Leads', 'Replied', 'Quoted', 'Bookings', 'Revenue', 'Cost per lead', 'Return'];

        return Download::sheet([$header, ...$rows], 'Campaigns', 'campaigns');
    }

    public function create(Request $request): Response
    {
        return Inertia::render('marketing/Form', ['campaign' => null, 'start' => $request->query('like') ? $this->draftFrom((int) $request->query('like')) : null, 'template' => $request->query('template')] + $this->formOptions());
    }

    public function edit(Campaign $campaign): Response
    {
        return Inertia::render('marketing/Form', ['campaign' => $this->form($campaign), 'start' => null, 'template' => null] + $this->formOptions());
    }

    public function store(CampaignRequest $request): RedirectResponse
    {
        $campaign = Campaign::query()->create($request->campaign() + ['created_by' => $request->user()->id]);
        Activity::log('campaign.added', "{$request->user()->name} made the campaign {$campaign->name}.", $campaign);

        return redirect()->route('marketing.show', $campaign)->with('success', $campaign->status === 'draft' ? 'Saved as a draft.' : $this->start($campaign));
    }

    public function update(CampaignRequest $request, Campaign $campaign): RedirectResponse
    {
        $data = $request->campaign();
        if ($request->isPosted()) {
            $this->changePosted($request, $campaign, $data);

            return redirect()->route('marketing.show', $campaign, 303)->with('success', 'Saved.');
        }
        $starts = $campaign->status === 'draft' && $data['status'] === 'active';
        // Editing does not restart something that was paused or finished on purpose.
        if ($campaign->status !== 'draft') {
            unset($data['status']);
        }
        $campaign->update($data);

        return redirect()->route('marketing.show', $campaign, 303)->with('success', $starts ? $this->start($campaign) : 'Saved.');
    }

    public function show(Campaign $campaign): Response
    {
        $numbers = $this->numbers->byCampaign(DateRange::of('all'))[$campaign->id] ?? $this->numbers->empty();

        return Inertia::render('marketing/Show', [
            'campaign' => $this->form($campaign) + ['paused_reason' => $campaign->paused_reason, 'created_at' => $campaign->created_at],
            'copies' => $this->desk->copies($campaign), 'byHand' => $campaign->status === 'draft' ? [] : $this->desk->byHand($campaign), 'accounts' => $this->accounts(),
            'numbers' => $numbers,
            'verdict' => $this->verdict($numbers, $campaign->platforms->isNotEmpty()),
            // An ad on two platforms has two lines a day.
            'days' => fn () => $campaign->stats()->toBase()->groupBy('date')->orderByDesc('date')->limit(400)->selectRaw('date, sum(spend) as spend, sum(impressions) as impressions, sum(clicks) as clicks')->get()
                ->map(fn ($day) => ['date' => $day->date, 'spend' => (float) $day->spend, 'impressions' => (int) $day->impressions, 'clicks' => (int) $day->clicks])->reverse()->values(),
            'groups' => array_map(fn (array $group) => $group['name'], Audiences::GROUPS),
            'leads' => fn () => $campaign->leads()->with('assignee')->latest('id')->limit(50)->get()->map(fn (Lead $l) => Present::leadBrief($l) + ['created_at' => $l->created_at, 'agent' => $l->assignee?->name, 'lost_reason' => $l->lost_reason]),
            'link' => LeadForm::page($campaign),
            'dearLead' => $this->rules->dearLead(),
        ]);
    }

    public function status(Request $request, Campaign $campaign): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in(['active', 'paused', 'completed'])]])['status'];
        $name = $request->user()->name;
        if ($campaign->status === 'draft' && $status === 'active') {
            return $this->done($this->start($campaign));
        }
        match ($status) {
            'active' => $this->desk->resume($campaign),
            'paused' => $this->desk->pause($campaign, "Paused by {$name}."),
            'completed' => $this->desk->finish($campaign),
        };
        Activity::log("campaign.{$status}", "{$name} set {$campaign->name} to {$status}.", $campaign);

        return $this->done(['active' => 'The campaign is on.', 'paused' => 'Paused.', 'completed' => 'Marked as finished.'][$status]);
    }

    /** Try again after an ad account refused it, or post it in an account that was connected later. */
    public function post(Campaign $campaign): RedirectResponse
    {
        if ($campaign->status !== 'active') {
            throw new UserFacing('Switch the campaign on first.');
        }

        return $this->done($this->start($campaign));
    }

    /** Ask the ad accounts now instead of waiting for the next half hour. */
    public function look(): RedirectResponse
    {
        SyncAds::dispatch(agency()->id, true);

        return $this->done('Looking now. The new numbers are here in a minute.');
    }

    public function practiceLead(Campaign $campaign, AdLeads $leads): RedirectResponse
    {
        $copy = $campaign->platforms()->made()->where('is_practice', true)->where('status', 'active')->first() ?? throw new UserFacing('The ad has to show first. In practice that takes about ten minutes, or press Look now.');
        $lead = $leads->practise($copy);

        return $this->done("{$lead->ref} has come in from this ad.");
    }

    /** Spend of one day, typed in by hand for an ad that no connected account shows. */
    public function stats(Request $request, Campaign $campaign): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:'.agency()->today()->toDateString()], 'spend' => ['required', 'numeric', 'between:0,99999999'],
            'impressions' => ['nullable', 'integer', 'min:0'], 'clicks' => ['nullable', 'integer', 'min:0'],
        ], ['date.before_or_equal' => 'This day has not happened yet.']);
        if ($this->desk->byHand($campaign) === [] && $campaign->platforms()->exists()) {
            throw new UserFacing('The spend of this campaign comes from your ad account by itself.');
        }
        CampaignStat::query()->updateOrCreate(['campaign_id' => $campaign->id, 'date' => $data['date'], 'platform_campaign_id' => null], ['spend' => $data['spend'], 'impressions' => $data['impressions'] ?? 0, 'clicks' => $data['clicks'] ?? 0, 'source' => 'manual']);

        return $this->done('Spend saved.');
    }

    public function write(Request $request, WritingDesk $desk): JsonResponse
    {
        $data = $request->validate(['destination' => ['nullable', 'string', 'max:120'], 'audience' => ['nullable', 'string', 'max:300'], 'from' => ['nullable', 'string', 'max:80'], 'for' => ['nullable', Rule::in(['search'])]]);

        return response()->json(isset($data['for']) ? $desk->searchAd(array_filter($data)) : ['text' => $desk->advert(array_filter($data))]);
    }

    public function photo(Request $request): JsonResponse
    {
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240']]);
        $path = Images::store($request->file('photo'), 'ads');

        return response()->json(['path' => $path, 'url' => Images::url($path)]);
    }

    public function destroy(Campaign $campaign): RedirectResponse
    {
        $this->desk->remove($campaign);
        Activity::log('campaign.removed', request()->user()->name." removed the campaign {$campaign->name}.", $campaign);

        return redirect()->route('marketing.index', status: 303)->with('success', 'Campaign removed. Its leads are still there.');
    }

    /** Start a campaign that is complete. Returns what to tell the person. */
    private function start(Campaign $campaign): string
    {
        if ($problems = $this->check->problems($campaign->only(['channels', 'creative', 'audience', 'budget_daily', 'budget_total']) + ['starts_on' => $campaign->starts_on?->toDateString() ?? agency()->today()->toDateString(), 'ends_on' => $campaign->ends_on?->toDateString()])) {
            throw new UserFacing(reset($problems));
        }
        $campaign->update(['status' => 'active', 'starts_on' => $campaign->starts_on ?? agency()->today()]);
        $this->desk->launch($campaign);
        $sent = $campaign->platforms->whereIn('status', ['waiting', 'review']);
        $names = $sent->where('is_practice', false)->map(fn ($copy) => $copy->provider === 'google_ads' ? 'Google' : 'Meta')->implode(' and ');

        return match (true) {
            $names !== '' => "The ad is on its way to {$names}. They look at it before it shows, which mostly takes less than a day.",
            $sent->isNotEmpty() => 'The campaign is on. You are practising, so nothing is posted and nothing is paid.',
            default => 'The campaign is on.',
        };
    }

    /** What an ad says stays as it is while it runs: for a platform every change is a new ad. */
    private function changePosted(CampaignRequest $request, Campaign $campaign, array $data): void
    {
        $budget = $campaign->budget_total !== null ? $data['budget_total'] : $data['budget_daily'];
        $isMoney = $budget !== ($campaign->budget_total ?? $campaign->budget_daily) || $data['ends_on'] !== $campaign->ends_on?->toDateString();
        if ($isMoney) {
            if (! $request->user()->canOpen(Page::Marketing, 3)) {
                throw new UserFacing('Someone with checker rights has to change the budget or the end date of an ad that runs.');
            }
            $this->desk->change($campaign, $budget, $data['ends_on']);
            Activity::log('campaign.changed', "{$request->user()->name} changed the budget or the dates of {$campaign->name}.", $campaign, ['budget' => $budget, 'ends_on' => $data['ends_on']]);
        }
        $campaign->update(['name' => $data['name']]);
    }

    /** The connected ad accounts, for the line about the last look. */
    private function accounts(): array
    {
        return $this->ads->connected()->map(fn (Integration $account) => [
            'provider' => $account->provider, 'name' => $account->definition()['name'], 'status' => $account->status, 'looked_at' => $account->config['synced_at'] ?? null, 'error' => $account->last_error,
            'sends_groups' => $account->config['sends_groups'] ?? false,
        ])->values()->all();
    }

    private function row(Campaign $c): array
    {
        return ['id' => $c->id, 'name' => $c->name, 'type' => $c->type, 'platform' => $c->platform, 'status' => $c->status, 'paused_reason' => $c->paused_reason, 'starts_on' => $c->starts_on?->toDateString(), 'ends_on' => $c->ends_on?->toDateString(),
            // The first thing that needs a look, such as an ad that was not approved.
            'trouble' => $c->platforms->first(fn (PlatformCampaign $copy) => in_array($copy->status, ['refused', 'stopped', 'failed'], true))?->only(['status', 'note'])];
    }

    private function form(Campaign $c): array
    {
        return $this->row($c) + [
            'goal' => explode(' ', (string) $c->type)[0], 'channels' => $c->channels, 'is_posted' => $c->platforms->isNotEmpty(), 'budget_kind' => $c->budget_total ? 'total' : 'daily', 'budget' => $c->budget_total ?? $c->budget_daily,
            'audience' => (object) $c->audience, 'creative' => (object) $c->creative, 'photo_url' => Images::url($c->creative['photo'] ?? null),
        ];
    }

    private function draftFrom(int $id): ?array
    {
        $campaign = Campaign::query()->find($id);

        return $campaign ? ['name' => "{$campaign->name} (copy)", 'starts_on' => null, 'ends_on' => null, 'is_posted' => false] + $this->form($campaign) : null;
    }

    private function formOptions(): array
    {
        // What a lead really cost in the last 90 days, for the estimate on the budget step.
        $recent = $this->numbers->byCampaign(DateRange::of('last_90'));

        return [
            'platforms' => AdPlatforms::NAMES, 'on' => CampaignRequest::switchedOn(), 'goals' => CampaignRequest::GOALS,
            'destinations' => ItineraryTemplate::query()->masters()->where('is_admin_only', false)->distinct()->orderBy('destination')->pluck('destination'),
            'costs' => Campaign::query()->get(['id', 'platform'])->groupBy('platform')->map(fn (Collection $group) => $this->numbers->total($group->map(fn ($c) => $recent[$c->id] ?? $this->numbers->empty()))['cost_per_lead'])->filter(),
            'limits' => ['cost_per_lead' => $this->rules->dearLead()],
            'accounts' => $this->accounts(), 'groups' => app(Audiences::class)->all(), 'questions' => collect(LeadForm::QUESTIONS)->except(LeadForm::ALWAYS)->map(fn (array $q) => $q['label']),
            'hasPrivacyPage' => filled(agency()->setting('leads.privacy_url')), 'buttons' => CampaignRequest::BUTTONS,
        ];
    }

    /** What to do next, from the return on the money. */
    private function verdict(array $n, bool $isCounted): array
    {
        return match (true) {
            $n['spend'] <= 0 && $isCounted => ['tone' => 'gray', 'label' => 'No spend yet', 'text' => 'What it costs comes in by itself. Then this page works out what a lead and a booking cost you.'],
            $n['spend'] <= 0 => ['tone' => 'gray', 'label' => 'No spend yet', 'text' => 'Add what you spend each day and this page works out what a lead and a booking cost you.'],
            $n['return'] >= 3 => ['tone' => 'green', 'label' => 'Doing well', 'text' => 'It earns more than three times what it costs. Raise the budget a little, about 20% a week.'],
            $n['return'] >= 1 => ['tone' => 'amber', 'label' => 'Breaking even', 'text' => 'It pays for itself. Try a new photo or a tighter audience before you spend more.'],
            $n['leads'] < 10 => ['tone' => 'amber', 'label' => 'Too early to say', 'text' => 'Judge a campaign after 7 days or 50 leads. Until then, answer every lead fast.'],
            default => ['tone' => 'red', 'label' => 'Losing money', 'text' => 'It costs more than it earns. Consider pausing it and moving the money to your best campaign.'],
        };
    }

    private function activity(Collection $campaigns): array
    {
        $ids = $campaigns->pluck('id');
        $leads = Lead::query()->with('campaign:id,name')->whereIn('campaign_id', $ids)->latest('created_at')->limit(6)->get()
            ->map(fn (Lead $l) => ['icon' => 'user-plus', 'tone' => 'green', 'text' => "New lead {$l->name} from {$l->campaign->name}", 'at' => $l->created_at, 'url' => route('leads.show', $l)]);
        $changes = ActivityLog::query()->where('subject_type', (new Campaign)->getMorphClass())->whereIn('subject_id', $ids)->latest('created_at')->limit(6)->get()
            ->map(fn (ActivityLog $a) => ['icon' => 'alarm', 'tone' => 'amber', 'text' => $a->description, 'at' => $a->created_at, 'url' => route('marketing.show', $a->subject_id)]);

        return $leads->concat($changes)->sortByDesc('at')->take(6)->values()->all();
    }
}
