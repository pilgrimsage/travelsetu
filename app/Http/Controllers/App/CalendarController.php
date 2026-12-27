<?php

namespace App\Http\Controllers\App;

use App\Enums\TripItemKind;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Models\Appointment;
use App\Models\CalendarEvent;
use App\Models\Task;
use App\Models\Trip;
use App\Models\User;
use App\Services\Calendar\CalendarFeed;
use App\Services\Calendar\Holidays;
use App\Services\Calendar\SlotFinder;
use App\Services\Payments\Ledger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CalendarController extends Controller
{
    /** Months shown by each long view. */
    private const LONG = ['quarter' => 3, 'half' => 6, 'year' => 12];

    public function index(Request $request, CalendarFeed $feed, SlotFinder $slots, Ledger $ledger): Response
    {
        $on = $this->day($request->query('on')) ?? agency()->today();
        $view = (string) $request->query('view', 'month');
        [$from, $to] = $this->period($request, $view, $on);
        $view = $from === null ? 'month' : $view;
        [$from, $to] = $from === null ? $this->period($request, 'month', $on) : [$from, $to];
        // A month is drawn with full weeks, so the days around it need their entries too.
        [$first, $last] = $view === 'month' ? [$from->startOfWeek(CarbonInterface::SUNDAY), $to->endOfWeek(CarbonInterface::SATURDAY)->startOfDay()] : [$from, $to];

        $country = array_key_exists((string) $request->query('country'), Holidays::countries()) ? (string) $request->query('country') : 'BT';
        $mode = $request->query('mode') === 'country' ? 'country' : 'mine';
        $entries = $feed->between($first, $last, $request->user());

        return Inertia::render('calendar/Index', [
            'view' => $view,
            'on' => $on->toDateString(),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'first' => $first->toDateString(),
            'last' => $last->toDateString(),
            'step' => $this->neighbours($view, $on, $from, $to),
            'mode' => $mode,
            'overlay' => $request->boolean('overlay'),
            'country' => $country,
            'countries' => Holidays::countries(),
            'types' => CalendarFeed::TYPES,
            'entries' => $entries,
            'tiles' => $feed->tiles($entries->filter(fn (array $e) => $e['until'] >= $from->toDateString() && $e['date'] <= $to->toDateString()), $from, $to),
            'holidays' => Holidays::between($first, $last, $country),
            'nextFestival' => fn () => collect(Holidays::between(agency()->today(), agency()->today()->addMonths(12), $country))->first(fn (array $day) => $day['kind'] === 'festival' && $day['date'] >= agency()->today()->toDateString()),
            'trips' => fn () => $this->trips($entries->pluck('trip_id')->filter()->unique()->all(), $request->user(), $ledger),
            'tasks' => fn () => Task::query()->pending()->visibleTo($request->user())->with(['assignee', 'lead', 'trip'])->orderByRaw('due_at is null, due_at asc')->limit(30)->get()->map(Present::task(...)),
            'openTasks' => fn () => Task::query()->pending()->visibleTo($request->user())->count(),
            'appointments' => fn () => Appointment::query()->with(['lead', 'customer', 'host'])->whereIn('status', ['proposed', 'pending', 'confirmed'])->where('starts_at', '>=', now()->subHour())->orderBy('starts_at')->limit(12)->get()->map(Present::appointment(...)),
            'days' => fn () => $this->bookingDays($slots),
            'departures' => fn () => $this->departures($request->user()),
            'options' => fn () => [
                'team' => User::query()->where('is_active', true)->orderBy('name')->get()->map(Present::person(...)),
                'trips' => Trip::query()->active()->with('customer:id,name')->orderBy('starts_on')->limit(100)->get()->map(fn (Trip $t) => ['id' => $t->id, 'label' => "{$t->customer->name}, {$t->title}"]),
            ],
            'bookingPage' => route('public.booking', agency()->form_key),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->check($request);
        $event = CalendarEvent::query()->create($this->columns($data) + ['created_by' => $request->user()->id]);

        if ($data['also_task'] ?? false) {
            Task::query()->create([
                'title' => $event->title, 'note' => $event->description, 'kind' => 'task', 'due_at' => $event->all_day ? $event->starts_at->addHours(9) : $event->starts_at,
                'trip_id' => $event->trip_id, 'assigned_to' => $event->user_id ?? $request->user()->id, 'created_by' => $request->user()->id,
            ]);
        }

        return $this->done('Added to the calendar.');
    }

    public function update(Request $request, CalendarEvent $event): RedirectResponse
    {
        $event->update($this->columns($this->check($request)));

        return $this->done('Saved.');
    }

    public function destroy(CalendarEvent $event): RedirectResponse
    {
        $event->delete();

        return $this->done('Removed from the calendar.');
    }

    /* ------------------------------------------------------------- pieces */

    private function check(Request $request): array
    {
        return $request->validate([
            'type' => ['required', Rule::in(array_keys(CalendarFeed::TYPES))],
            'title' => ['required', 'string', 'max:200'],
            'day' => ['required', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:day'],
            'time' => ['nullable', 'date_format:H:i'],
            'trip_id' => ['nullable', 'integer', 'exists:trips,id'],
            'user_id' => ['nullable', Rule::exists('users', 'id')->where('agency_id', agency()->id)->where('is_active', true)],
            'note' => ['nullable', 'string', 'max:1000'],
            'also_task' => ['boolean'],
        ], ['until.after_or_equal' => 'The last day can’t be before the first day.']);
    }

    private function columns(array $data): array
    {
        $starts = agency()->localTime($data['day'].' '.($data['time'] ?? '00:00'));

        return [
            'type' => $data['type'], 'title' => $data['title'], 'description' => $data['note'] ?? null, 'starts_at' => $starts, 'all_day' => blank($data['time'] ?? null),
            'ends_at' => isset($data['until']) && $data['until'] !== $data['day'] ? agency()->localTime($data['until'].' 23:00') : null,
            'trip_id' => $data['trip_id'] ?? null, 'user_id' => $data['user_id'] ?? null,
        ];
    }

    private function day(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && preg_match('/^20\d\d-\d\d-\d\d$/', $value) ? rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $value), null, false) : null;
    }

    /** @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable} */
    private function period(Request $request, string $view, CarbonImmutable $on): array
    {
        if ($view === 'custom') {
            [$from, $to] = [$this->day($request->query('from')), $this->day($request->query('to'))];
            if ($from === null || $to === null) {
                return [null, null];
            }
            [$from, $to] = $from->gt($to) ? [$to, $from] : [$from, $to];

            return [$from, $to->min($from->addMonths(12))];
        }

        return match ($view) {
            'day' => [$on, $on],
            'week' => [$on->startOfWeek(CarbonInterface::SUNDAY), $on->endOfWeek(CarbonInterface::SATURDAY)->startOfDay()],
            'month' => [$on->startOfMonth(), $on->endOfMonth()->startOfDay()],
            'quarter' => [$on->startOfQuarter(), $on->endOfQuarter()->startOfDay()],
            'half' => [$start = $on->startOfYear()->addMonths($on->month > 6 ? 6 : 0), $start->addMonths(6)->subDay()],
            'year' => [$on->startOfYear(), $on->endOfYear()->startOfDay()],
            default => [null, null],
        };
    }

    /** The dates the arrows go to. */
    private function neighbours(string $view, CarbonImmutable $on, CarbonImmutable $from, CarbonImmutable $to): ?array
    {
        [$back, $next] = match (true) {
            $view === 'custom' => [null, null],
            $view === 'day' => [$on->subDay(), $on->addDay()],
            $view === 'week' => [$on->subWeek(), $on->addWeek()],
            $view === 'month' => [$from->subMonth(), $from->addMonth()],
            default => [$from->subMonths(self::LONG[$view]), $to->addDay()],
        };

        return $back ? ['back' => $back->toDateString(), 'next' => $next->toDateString()] : null;
    }

    /** What the trip card on the right shows. */
    private function trips(array $ids, User $user, Ledger $ledger): array
    {
        if ($user->accessLevel('bookings')->value < 1) {
            return [];
        }
        $seesMoney = $user->accessLevel('payments')->value > 0;
        $next = Trip::query()->active()->where('starts_on', '>=', agency()->today())->orderBy('starts_on')->value('id');

        return Trip::query()->with(['customer:id,name', 'owner:id,name', 'items', 'invoices.payments', 'ledgerEntries', 'payments'])
            ->whereIn('id', array_slice(array_filter([$next, ...$ids]), 0, 80))->get()
            ->map(function (Trip $trip) use ($ledger, $seesMoney, $next) {
                $hotels = $trip->items->where('kind', TripItemKind::Hotel);
                $vehicle = $trip->items->first(fn ($item) => $item->kind === TripItemKind::Transport);
                $money = $seesMoney ? $ledger->summary($trip) : null;

                return Present::trip($trip) + [
                    'lead' => $trip->customer->name, 'owner' => $trip->owner?->name, 'vehicle' => $vehicle ? trim($vehicle->name.($vehicle->vendor ? ", {$vehicle->vendor}" : '')) : null,
                    'hotels' => $hotels->count(), 'hotels_booked' => $hotels->where('status', 'confirmed')->count(),
                    'paid_percent' => $money && $money['charged'] > 0 ? (int) round(min(1, $money['paid'] / $money['charged']) * 100) : null, 'is_next' => $trip->id === $next,
                ];
            })->keyBy('id')->all();
    }

    /** The next two weeks with how many calls are on each day. */
    private function bookingDays(SlotFinder $slots): array
    {
        $today = agency()->today();
        $booked = Appointment::query()->whereNotIn('status', ['cancelled'])->whereBetween('starts_at', [agency()->localTime($today->toDateString().' 00:00'), agency()->localTime($today->addDays(14)->toDateString().' 00:00')])
            ->get(['id', 'starts_at'])->countBy(fn (Appointment $a) => $a->starts_at->setTimezone(agency()->timezone)->toDateString());

        return array_map(fn (int $i) => [
            'date' => $day = $today->addDays($i)->toDateString(), 'booked' => $booked[$day] ?? 0, 'open' => $slots->worksOn($today->addDays($i)),
        ], range(0, 13));
    }

    private function departures(User $user): array
    {
        if ($user->accessLevel('bookings')->value < 1) {
            return [];
        }

        return Trip::query()->active()->with(['customer:id,name', 'items'])->where('starts_on', '>=', agency()->today())->orderBy('starts_on')->limit(6)->get()
            ->map(fn (Trip $trip) => Present::trip($trip) + ['lead' => $trip->customer->name, 'gaps' => $trip->items->whereIn('status', ['pending', 'requested'])->pluck('name')->take(3)->values(), 'gap_count' => $trip->items->whereIn('status', ['pending', 'requested'])->count()])->all();
    }
}
