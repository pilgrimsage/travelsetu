<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Services\Activity;
use App\Services\Leads\Funnel;
use App\Support\DateRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The whole journey of a traveller, as a map the agency can shape. */
class FunnelController extends Controller
{
    public function __construct(private readonly Funnel $funnel) {}

    public function index(Request $request): Response
    {
        $range = DateRange::fromRequest($request, 'last_90');

        return Inertia::render('funnel/Index', [
            'range' => $range->toArray(),
            'lanes' => fn () => $this->funnel->lanes(),
            'amounts' => fn () => $this->funnel->counts(...$range->moments()),
            'isDefault' => fn () => ! isset(agency()->settings['funnel']),
        ]);
    }

    /** Save the steps, or put the first ones back when no lanes are sent. */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lanes' => ['present', 'nullable', 'array:'.implode(',', array_keys(Funnel::LANES))],
            'lanes.*' => ['array', 'max:20'],
            'lanes.*.*.id' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_-]+$/', 'distinct'],
            'lanes.*.*.title' => ['required', 'string', 'max:60'],
            'lanes.*.*.hint' => ['nullable', 'string', 'max:120'],
            'lanes.*.*.icon' => ['nullable', 'string', 'max:40', 'regex:/^[a-z-]+$/'],
        ], ['lanes.*.*.title.required' => 'Every step needs a name.', 'lanes.*.max' => 'A lane holds 20 steps at most.']);
        $this->funnel->save($data['lanes']);
        Activity::log('funnel.saved', $data['lanes'] === null ? 'The sales funnel was set back to the first steps.' : 'The sales funnel was changed.', agency());

        return $this->done($data['lanes'] === null ? 'The first steps are back.' : 'Your funnel is saved.');
    }
}
