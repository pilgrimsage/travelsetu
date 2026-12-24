<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Services\Reports\DashboardNumbers;
use App\Support\DateRange;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardNumbers $numbers): Response
    {
        $range = DateRange::fromRequest($request, 'last_30');

        return Inertia::render('dashboard/Index', [
            'range' => $range->toArray(),
            'onboarding' => $numbers->onboarding(),
            'journey' => $numbers->journey(),
            'cards' => $numbers->cards($range),
            'calls' => $numbers->calls($range),
            'spend' => $numbers->spend($range),
            'weekly' => $numbers->weekly(),
            'sources' => $numbers->sources($range),
            'recent' => $numbers->recent(),
            'automations' => $numbers->automationRuns(),
        ]);
    }
}
