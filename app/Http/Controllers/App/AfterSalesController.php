<?php

namespace App\Http\Controllers\App;

use App\Enums\Channel;
use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Models\AftersalesRule;
use App\Models\Customer;
use App\Models\Outreach;
use App\Services\Activity;
use App\Services\AfterSales\AfterSales;
use App\Services\AfterSales\WordingApproval;
use App\Services\Ai\WritingDesk;
use App\Services\Customers\CustomerBook;
use App\Services\Messaging\ChannelManager;
use App\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Staying in touch with people who already travelled. */
class AfterSalesController extends Controller
{
    /** The channels a business may start a chat on. */
    private const CHANNELS = [Channel::WhatsApp, Channel::Email];

    public function __construct(private readonly AfterSales $afterSales, private readonly CustomerBook $book, private readonly WordingApproval $approval) {}

    public function index(Request $request): Response
    {
        $tab = in_array($request->query('tab'), ['auto', 'once'], true) ? $request->query('tab') : 'people';
        $segment = array_key_exists((string) $request->query('segment'), CustomerBook::AFTERSALES) ? $request->query('segment') : null;
        $search = trim((string) $request->query('q'));
        $range = DateRange::fromRequest($request, 'all');

        return Inertia::render('aftersales/Index', [
            'tab' => $tab, 'segment' => $segment, 'q' => $search, 'range' => $range->toArray(),
            'segments' => function () {
                $counts = $this->book->aftersalesCounts();

                return collect(CustomerBook::AFTERSALES)->map(fn (array $row, string $key) => ['key' => $key, 'count' => $counts[$key]] + $row)->values()->all();
            },
            'everyone' => fn () => $this->book->travelled()->count(),
            'booked' => fn () => Outreach::query()->whereNotNull('booked_at')->count(),
            'rules' => fn () => $this->rules(),
            'people' => fn () => $tab === 'people' ? $this->people($segment, $search, $range) : null,
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form(null, $request->query('type') === 'once' ? 'once' : 'auto', array_key_exists((string) $request->query('segment'), CustomerBook::AFTERSALES) ? $request->query('segment') : null);
    }

    public function show(AftersalesRule $rule): Response
    {
        return $this->form($rule, $rule->type);
    }

    public function store(Request $request): RedirectResponse
    {
        $rule = AftersalesRule::query()->create($this->validated($request) + ['type' => $request->input('type') === 'once' ? 'once' : 'auto', 'created_by' => $request->user()->id, 'enabled' => false]);
        $message = $this->start($rule, $request);
        Activity::log('aftersales.created', "The after-sales message \"{$rule->name}\" was made.", $rule);

        return redirect()->route('aftersales.show', $rule)->with('success', $message);
    }

    public function update(Request $request, AftersalesRule $rule): RedirectResponse
    {
        if ($rule->completed_at !== null) {
            throw new UserFacing('This message already went out. Make a new one instead.');
        }
        $rule->update($this->validated($request, $rule));
        // New wording has to be checked by WhatsApp again before it may run.
        if ($rule->enabled && $this->approval->of($rule->load('template'))['state'] !== 'approved' && ! $this->isSandbox($rule)) {
            $rule->update(['enabled' => false]);

            return $this->done('Saved and paused. WhatsApp has to approve the new wording first.');
        }

        return $this->done('Saved.');
    }

    public function submit(Request $request, AftersalesRule $rule): RedirectResponse
    {
        $template = $this->approval->submit($rule->load('template'), $request->user());

        return $this->done($template->approval === 'approved' ? 'Approved.' : 'Sent to WhatsApp. They usually answer within a day.');
    }

    public function toggle(AftersalesRule $rule): RedirectResponse
    {
        if (! $rule->enabled) {
            $this->mustBeReady($rule);
        }
        $rule->update(['enabled' => ! $rule->enabled]);
        Activity::log('aftersales.toggled', "\"{$rule->name}\" was switched ".($rule->enabled ? 'on' : 'off').'.', $rule);

        return $this->done($rule->enabled ? ($rule->type === 'once' ? 'Scheduled.' : 'It is running.') : 'Switched off.');
    }

    public function destroy(AftersalesRule $rule): RedirectResponse
    {
        if ($rule->outreach()->exists()) {
            throw new UserFacing('People already got this message, so its results are kept. Switch it off instead.');
        }
        $rule->delete();

        return redirect()->route('aftersales.index', ['tab' => $rule->type])->with('success', "{$rule->name} is deleted.");
    }

    /** Who fits right now, while someone is still filling in the form. */
    public function audience(Request $request): JsonResponse
    {
        $data = $request->validate(['segment' => ['nullable', Rule::in(array_keys(CustomerBook::AFTERSALES))]] + $this->triggerRules($request));
        $group = $this->book->inSegment($this->book->travelled(), $data['segment'] ?? null)->whereNull('marketing_paused_at');
        $rule = new AftersalesRule(['segment' => $data['segment'] ?? null, 'trigger' => $data['trigger'], 'channel' => 'whatsapp', 'type' => $request->input('type')]);

        return response()->json(['group' => $group->count(), 'today' => $this->afterSales->audience($rule)->count(), 'names' => (clone $group)->orderByDesc('last_back_on')->limit(8)->pluck('name'), 'example' => (clone $group)->orderByDesc('last_back_on')->first()?->only(['name', 'last_destination'])]);
    }

    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate(['channel' => ['required', Rule::in(array_column(self::CHANNELS, 'value'))], 'message' => ['required', 'string', 'max:1000']], ['message.required' => 'Write the message first.']);
        $this->afterSales->test($request->user(), Channel::from($data['channel']), $data['message']);

        return $this->done('A test is on its way to you.');
    }

    public function write(Request $request, WritingDesk $desk): JsonResponse
    {
        $data = $request->validate(['segment' => ['nullable', 'string', 'max:30'], 'current' => ['nullable', 'string', 'max:2000'], 'customer_id' => ['nullable', 'integer', 'exists:customers,id']]);
        $text = $desk->outreach((string) ($data['segment'] ?? 'everyone'), (string) ($data['current'] ?? ''));
        if (isset($data['customer_id'])) {
            $customer = $this->book->everyone()->findOrFail($data['customer_id']);
            $text = $this->afterSales->fill($text, $customer->firstName(), $customer->last_destination, mb_strtolower($this->book->nextOccasion($customer)['kind'] ?? '') ?: null);
        }

        return response()->json(['text' => $text]);
    }

    private function form(?AftersalesRule $rule, string $type, ?string $segment = null): Response
    {
        $channels = app(ChannelManager::class);

        return Inertia::render('aftersales/Form', [
            'type' => $type, 'segment' => $segment,
            'rule' => fn () => $rule ? $this->present($rule->load('template'), $this->afterSales->results()[$rule->id] ?? null) + ['last' => $rule->outreach()->with('customer')->where('status', 'sent')->latest('sent_at')->limit(8)->get()->map(fn (Outreach $o) => ['id' => $o->id, 'customer' => $o->customer->only(['id', 'name']), 'at' => $o->sent_at, 'opened' => $o->opened_at !== null, 'replied' => $o->replied_at !== null, 'booked' => $o->booked_at !== null])->all()] : null,
            'segments' => function () {
                $counts = $this->book->aftersalesCounts();

                return [['key' => null, 'name' => 'Everyone back home', 'why' => 'All past travellers', 'icon' => 'users', 'count' => $this->book->travelled()->count()], ...collect(CustomerBook::AFTERSALES)->map(fn (array $row, string $key) => ['key' => $key, 'count' => $counts[$key]] + $row)->values()->all()];
            },
            'channels' => array_map(fn (Channel $channel) => ['key' => $channel->value, 'ready' => $channels->canSend($channel), 'sandbox' => (bool) $channels->integration($channel)?->isSandbox()], self::CHANNELS),
            'maxPerMonth' => (int) agency()->setting('aftersales.max_per_month'),
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function rules(): array
    {
        $results = $this->afterSales->results();
        $counts = $this->book->aftersalesCounts();
        $everyone = $this->book->travelled()->count();

        return AftersalesRule::query()->with('template')->orderBy('type')->orderBy('id')->get()
            ->map(fn (AftersalesRule $rule) => $this->present($rule, $results[$rule->id] ?? null) + ['people' => $rule->segment ? $counts[$rule->segment] ?? 0 : $everyone])->all();
    }

    private function people(?string $segment, string $search, DateRange $range): mixed
    {
        $query = $this->book->inSegment($this->book->travelled(), $segment);
        $range->onDate($query, 'last_back_on');
        $page = $query->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->whereLike('name', "%{$search}%")->orWhereLike('email', "%{$search}%")->orWhereLike('last_destination', "%{$search}%")))
            ->orderByDesc('last_back_on')->orderBy('id')->paginate(15)->withQueryString();
        $running = $this->rulesOf($page->getCollection()->pluck('id'));

        return $page->through(fn (Customer $customer) => $customer->only(['id', 'name', 'phone', 'email', 'spent', 'last_destination']) + [
            'back_on' => $customer->last_back_on->toDateString(), 'reviewed' => $customer->reviewed_last, 'paused' => $customer->marketing_paused_at !== null, 'pause_reason' => $customer->marketing_pause_reason,
            'occasion' => $this->book->nextOccasion($customer), 'rules' => $running[$customer->id] ?? [],
        ]);
    }

    /** Which running messages each of these people falls under. */
    private function rulesOf(Collection $ids): array
    {
        $found = [];
        foreach (AftersalesRule::query()->where('enabled', true)->whereNull('completed_at')->orderBy('id')->get() as $rule) {
            foreach ($this->book->inSegment($this->book->travelled(), $rule->segment)->whereNull('marketing_paused_at')->whereIn('id', $ids)->pluck('id') as $id) {
                $found[$id][] = ['id' => $rule->id, 'name' => $rule->name, 'type' => $rule->type];
            }
        }

        return $found;
    }

    private function present(AftersalesRule $rule, ?array $results): array
    {
        return $rule->only(['id', 'type', 'name', 'segment', 'trigger', 'channel', 'message', 'enabled', 'last_run_at', 'completed_at']) + [
            'segment_name' => CustomerBook::AFTERSALES[$rule->segment]['name'] ?? 'Everyone back home', 'approval' => $this->approval->of($rule), 'results' => $results ?? ['sent' => 0, 'opened' => 0, 'replied' => 0, 'booked' => 0],
        ];
    }

    /** A checker saves and starts in one go. Anyone else saves a draft. */
    private function start(AftersalesRule $rule, Request $request): string
    {
        if (! $request->boolean('start')) {
            return 'Saved as a draft.';
        }
        if (! $request->user()->canOpen('aftersales', 3)) {
            return 'Saved. Someone with checker rights can switch it on.';
        }
        try {
            $this->mustBeReady($rule);
        } catch (UserFacing $e) {
            return 'Saved as a draft. '.$e->getMessage();
        }
        $rule->update(['enabled' => true]);

        return $rule->type === 'once' ? 'Scheduled.' : 'It is running now.';
    }

    private function mustBeReady(AftersalesRule $rule): void
    {
        $channel = Channel::from($rule->channel);
        if (! app(ChannelManager::class)->canSend($channel)) {
            throw new UserFacing("Connect {$channel->label()} in Settings first.");
        }
        if ($rule->completed_at !== null) {
            throw new UserFacing('This message already went out.');
        }
        if ($rule->type === 'once' && CarbonImmutable::parse("{$rule->trigger['date']} {$rule->trigger['time']}", agency()->timezone)->isPast()) {
            throw new UserFacing('The date is already over. Pick a new one.');
        }
        if (! $this->isSandbox($rule) && $this->approval->of($rule->loadMissing('template'))['state'] !== 'approved') {
            throw new UserFacing('WhatsApp has to approve the wording first.');
        }
    }

    private function isSandbox(AftersalesRule $rule): bool
    {
        return (bool) app(ChannelManager::class)->integration(Channel::from($rule->channel))?->isSandbox();
    }

    private function validated(Request $request, ?AftersalesRule $rule = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'segment' => ['nullable', Rule::in(array_keys(CustomerBook::AFTERSALES))], 'channel' => ['required', Rule::in(array_column(self::CHANNELS, 'value'))],
            'message' => ['required', 'string', 'max:1000'],
        ] + $this->triggerRules($request, $rule), ['name.required' => 'Give it a name.', 'message.required' => 'Write the message first.', 'trigger.date.required_if' => 'Pick the date it should go out.', 'trigger.time.*' => 'Pick a time between 09:00 and 20:30.', 'trigger.days.*' => 'Pick 0 to 60 days.', 'trigger.months.*' => 'Pick 1 to 48 months.', 'trigger.date.after_or_equal' => 'This date is already over.']);

        preg_match_all('/\{([^}]*)\}/', $data['message'], $found);
        if ($unknown = array_diff($found[1], AfterSales::PLACEHOLDERS)) {
            throw ValidationException::withMessages(['message' => 'I do not know {'.reset($unknown).'}. Use {name}, {dest} or {occasion}.']);
        }
        if ($data['channel'] === Channel::WhatsApp->value && ! $request->routeIs('aftersales.audience') && preg_match('/^\s*\{|\}\s*$/', $data['message'])) {
            throw ValidationException::withMessages(['message' => 'WhatsApp refuses a message that starts or ends with a blank. Put a word around it, like "Hello {name}".']);
        }

        return ['segment' => $data['segment'] ?? null, 'trigger' => array_filter($data['trigger'], fn ($value) => $value !== null)] + $data;
    }

    private function triggerRules(Request $request, ?AftersalesRule $rule = null): array
    {
        $isOnce = ($rule?->type ?? $request->input('type')) === 'once';

        return [
            'trigger.kind' => ['required', Rule::in($isOnce ? ['date'] : ['after_trip', 'on_day', 'quiet'])],
            'trigger.days' => ['nullable', 'required_if:trigger.kind,after_trip', 'integer', 'min:0', 'max:60'],
            'trigger.months' => ['nullable', 'required_if:trigger.kind,quiet', 'integer', 'min:1', 'max:48'],
            'trigger.occasion' => ['nullable', Rule::in(['birthday', 'anniversary'])],
            'trigger.date' => $request->routeIs('aftersales.audience') ? ['nullable'] : ['nullable', 'required_if:trigger.kind,date', 'date', 'after_or_equal:'.agency()->today()->toDateString()],
            'trigger.time' => ['nullable', 'required_if:trigger.kind,date', 'date_format:H:i', 'after_or_equal:09:00', 'before_or_equal:20:30'],
        ];
    }
}
