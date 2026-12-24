<?php

namespace App\Http\Controllers\App;

use App\Enums\Channel;
use App\Enums\TripStatus;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Http\Requests\CustomerRequest;
use App\Models\Customer;
use App\Models\Trip;
use App\Models\User;
use App\Services\Activity;
use App\Services\AfterSales\AfterSales;
use App\Services\Calls\CallDesk;
use App\Services\Customers\CustomerBook;
use App\Services\Customers\CustomerEraser;
use App\Services\Customers\CustomerRecord;
use App\Services\Leads\LeadIntake;
use App\Services\Payments\TcsDesk;
use App\Services\Trips\Destinations;
use App\Support\DateRange;
use App\Support\Download;
use App\Support\Money;
use App\Support\Sequence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** Everyone who booked a trip, and what you know about them. */
class CustomerController extends Controller
{
    public function __construct(private readonly CustomerBook $book) {}

    public function index(Request $request): Response
    {
        $show = in_array($request->query('show'), ['coming', 'travelled'], true) ? $request->query('show') : 'all';
        $segment = array_key_exists((string) $request->query('segment'), CustomerBook::SEGMENTS) ? $request->query('segment') : null;
        $range = DateRange::fromRequest($request, 'all');

        return Inertia::render('customers/Index', [
            'show' => $show, 'segment' => $segment, 'q' => trim((string) $request->query('q')), 'range' => $range->toArray(),
            'amounts' => function () use ($request) {
                $row = $this->filtered($request)->toBase()->selectRaw('count(*) as everyone, count(next_trip_on) as coming')->first();

                return ['all' => $row->everyone, 'coming' => $row->coming, 'travelled' => $row->everyone - $row->coming];
            },
            'segments' => function () {
                $counts = $this->book->segmentCounts();

                return collect(CustomerBook::SEGMENTS)->map(fn (array $segment, string $key) => ['key' => $key, 'count' => $counts[$key]] + $segment)->values()->all();
            },
            'customers' => fn () => $this->filtered($request, $show)->orderByRaw('coalesce(next_trip_on, last_back_on) desc')->orderBy('id')->paginate(15)->withQueryString()->through($this->row(...)),
        ]);
    }

    public function export(Request $request): FileResponse
    {
        $rows = $this->filtered($request, (string) $request->query('show', 'all'))->orderBy('name')->get()->map(fn (Customer $c) => [
            $c->name, $c->phone, $c->email, $c->city, $c->trips_count, $c->spent, $c->last_destination, $c->last_back_on?->toDateString(), $c->next_trip_on?->toDateString(),
            implode(', ', array_column($this->book->segmentsOf($c), 'name')), $c->born_on?->toDateString(), $c->married_on?->toDateString(), $c->marketing_paused_at ? 'No' : 'Yes', $c->notes,
        ])->all();
        Activity::log('customers.exported', count($rows).' customers were downloaded.');

        return Download::sheet([['Name', 'Phone', 'Email', 'City', 'Trips', 'Spent', 'Last trip', 'Back on', 'Next trip', 'Segments', 'Birthday', 'Anniversary', 'May get offers', 'Notes'], ...$rows], 'Customers', 'customers');
    }

    public function show(Request $request, Customer $customer, CustomerRecord $record): Response
    {
        $customer = $this->book->everyone()->findOrFail($customer->id);
        $tab = array_key_exists((string) $request->query('tab'), CustomerRecord::TABS) ? $request->query('tab') : 'trips';

        return Inertia::render('customers/Show', [
            'customer' => fn () => $record->header($customer, $request->user()), 'tab' => $tab, 'tabCounts' => fn () => $record->counts($customer),
            'data' => fn () => $record->tab($customer, $tab, $request->user()),
            'segments' => CustomerBook::SEGMENTS, 'aims' => CallDesk::AIMS,
            'team' => fn () => User::query()->where('is_active', true)->orderBy('name')->get()->map(Present::person(...))->all(),
        ]);
    }

    /** Someone who travelled with you before you used TravelSetu. */
    public function store(CustomerRequest $request, Destinations $destinations): RedirectResponse
    {
        $data = $request->validated();
        $customer = DB::transaction(function () use ($data, $request, $destinations) {
            $customer = Customer::query()->create(['source' => $data['source'] ?? 'Added by hand'] + collect($data)->except('trip')->all());
            $trip = $data['trip'];
            $customer->trips()->create([
                'ref' => Sequence::reference('trip', 'TR'), 'owner_id' => $request->user()->id, 'title' => $trip['destination'], 'destination' => $trip['destination'], 'destination_type' => $destinations->typeOf($trip['destination']),
                'starts_on' => $trip['starts_on'], 'ends_on' => $trip['ends_on'], 'adults' => $trip['adults'], 'group_type' => $trip['group_type'] ?? null, 'total' => Money::round($trip['total'] ?? 0), 'currency' => agency()->currency,
                'status' => TripStatus::Completed, 'completed_at' => agency()->localTime($trip['ends_on'].' 20:00'), 'portal_token' => Str::random(40),
            ]);

            return $customer;
        });

        return redirect()->route('customers.show', $customer)->with('success', "{$customer->name} is added.");
    }

    public function update(CustomerRequest $request, Customer $customer, TcsDesk $tcs): RedirectResponse
    {
        $data = $request->validated();
        $pan = $customer->taxPan();
        if (isset($data['preferences'])) {
            $data['preferences'] = array_filter($data['preferences'], 'filled');
        }
        $customer->update($data);
        // The TCS rate depends on it.
        if ($customer->taxPan() !== $pan) {
            $tcs->recountFor($customer);
        }

        return $this->done('Saved.');
    }

    /** They want to travel again: a new lead with what you already know. */
    public function enquiry(Request $request, Customer $customer, LeadIntake $intake): RedirectResponse
    {
        abort_unless($request->user()->canOpen('leads', 2), 403);
        $data = $request->validate(['destination' => ['nullable', 'string', 'max:120'], 'travel_date' => ['nullable', 'date', 'after_or_equal:today'], 'adults' => ['required', 'integer', 'min:1', 'max:500'], 'children' => ['nullable', 'integer', 'min:0', 'max:500'], 'requests' => ['nullable', 'string', 'max:2000']]);
        $last = $customer->trips()->latest('starts_on')->first();
        $lead = $intake->capture($data + [
            'channel' => filled($customer->phone) ? Channel::WhatsApp : Channel::Email, 'name' => $customer->name, 'phone' => $customer->phone, 'email' => $customer->email, 'language' => $customer->language,
            'source' => 'Repeat customer', 'trip_type' => $last?->group_type, 'hotel_category' => $customer->preferences['hotel'] ?? null, 'assigned_to' => $last?->owner_id ?? $request->user()->id, 'created_by' => $request->user()->id,
        ]);

        return redirect()->route('leads.show', $lead)->with('success', "A new enquiry for {$customer->name} is open.");
    }

    public function offer(Request $request, Customer $customer, AfterSales $afterSales): RedirectResponse
    {
        $data = $request->validate(['channel' => ['required', Rule::in(['whatsapp', 'email'])], 'message' => ['required', 'string', 'max:2000']], ['message.required' => 'Write the message first.']);
        $afterSales->sendByHand($this->book->everyone()->findOrFail($customer->id), Channel::from($data['channel']), $data['message'], $request->user());

        return $this->done("Sent to {$customer->name}.");
    }

    /** Stop or allow offers. Messages about a running trip still go out. */
    public function pause(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate(['paused' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:190']]);
        $customer->update($request->boolean('paused') ? ['marketing_paused_at' => now(), 'marketing_pause_reason' => $data['reason'] ?? 'Asked not to get offers'] : ['marketing_paused_at' => null, 'marketing_pause_reason' => null]);

        return $this->done($request->boolean('paused') ? 'They get no more offers.' : 'They can get offers again.');
    }

    public function note(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000'], 'pinned' => ['boolean']], ['body.required' => 'Write the note first.']);
        $customer->noteList()->create(['user_id' => $request->user()->id, 'body' => $data['body'], 'is_pinned' => $request->boolean('pinned')]);

        return $this->done('Note saved.');
    }

    public function destroy(Request $request, Customer $customer, CustomerEraser $eraser): RedirectResponse
    {
        $name = $customer->name;
        $eraser->forget($customer, $request->user());

        return redirect()->route('customers.index')->with('success', "The personal details of {$name} are removed.");
    }

    private function filtered(Request $request, string $show = 'all'): Builder
    {
        $search = trim((string) $request->query('q'));
        $query = $this->book->inSegment($this->book->query(), $request->query('segment'));
        DateRange::fromRequest($request, 'all')->onDate($query, DB::raw('coalesce(next_trip_on, last_back_on)'));

        return $query->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereLike('name', "%{$search}%")->orWhereLike('email', "%{$search}%")->orWhereLike('phone', "%{$search}%")->orWhereLike('last_destination', "%{$search}%")))
            ->when($show === 'coming', fn (Builder $q) => $q->whereNotNull('next_trip_on'))->when($show === 'travelled', fn (Builder $q) => $q->whereNull('next_trip_on'));
    }

    private function row(Customer $customer): array
    {
        return $customer->only(['id', 'name', 'email', 'phone', 'trips_count', 'spent', 'last_destination', 'notes']) + [
            'last_back_on' => $customer->last_back_on?->toDateString(), 'next_trip_on' => $customer->next_trip_on?->toDateString(), 'paused' => $customer->marketing_paused_at !== null,
            'segments' => $this->book->segmentsOf($customer), 'occasion' => $this->book->nextOccasion($customer),
        ];
    }
}
