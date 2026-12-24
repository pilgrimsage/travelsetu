<?php

namespace App\Http\Controllers\Platform;

use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Models\Plan;
use App\Services\Platform\AgencyDesk;
use App\Services\Platform\PlatformNumbers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Agencies that use TravelSetu. Shows counts, never travellers or messages. */
class AgencyController extends Controller
{
    private const STATUSES = ['trial', 'active', 'past_due', 'suspended', 'cancelled'];

    public function __construct(private readonly PlatformNumbers $numbers, private readonly AgencyDesk $desk) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:80'], 'status' => ['nullable', Rule::in(self::STATUSES)]]) + ['search' => null, 'status' => null];

        return Inertia::render('platform/Agencies', [
            'filters' => $filters,
            'agencies' => fn () => $this->numbers->agencies($filters['search'], $filters['status']),
            'totals' => fn () => Agency::query()->groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status'),
        ]);
    }

    public function show(Agency $agency): Response
    {
        return Inertia::render('platform/Agency', [
            'account' => fn () => $this->numbers->agency($agency),
            'plans' => fn () => Plan::query()->orderBy('sort')->get(['id', 'name', 'price_monthly', 'price_yearly', 'currency']),
        ]);
    }

    /** Move the agency to another plan, or give it more time to try. */
    public function update(Request $request, Agency $agency): RedirectResponse
    {
        $data = $request->validate([
            'plan_id' => ['sometimes', 'required', Rule::exists('plans', 'id')],
            'trial_until' => ['sometimes', 'required', 'date_format:Y-m-d', 'after:today', 'before:+1 year'],
        ], ['trial_until.after' => 'Pick a day from tomorrow on.', 'trial_until.before' => 'Pick a day within one year.']);

        if (isset($data['plan_id'])) {
            $this->desk->movePlan($agency, Plan::query()->findOrFail($data['plan_id']), $request->user());
        }
        if (isset($data['trial_until'])) {
            $this->desk->extendTrial($agency, $data['trial_until'], $request->user());
        }

        return $this->done('Saved.');
    }

    public function suspend(Request $request, Agency $agency): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']], ['reason.required' => 'Write a reason. The agency reads it when they sign in.']);
        if (! $agency->canWork()) {
            throw new UserFacing('This agency is already paused.');
        }
        $this->desk->suspend($agency, $data['reason'], $request->user());

        return $this->done("{$agency->name} is paused.");
    }

    public function activate(Request $request, Agency $agency): RedirectResponse
    {
        $this->desk->activate($agency, $request->user());

        return $this->done("{$agency->name} can work again.");
    }
}
