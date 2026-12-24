<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\AiUsage;
use App\Services\Reports\DashboardNumbers;
use App\Services\Reports\SpendSheet;
use App\Support\DateRange;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What the AI and the ads cost, provider by provider and campaign by campaign.
 */
class SpendController extends Controller
{
    public function __invoke(Request $request, SpendSheet $sheet, DashboardNumbers $numbers): Response
    {
        $range = DateRange::fromRequest($request, 'last_30');

        return Inertia::render('spend/Index', [
            'range' => $range->toArray(),
            'sheet' => $sheet->build($range),
            'month' => ['cost' => (float) DateRange::of('month')->onTime(AiUsage::query(), 'created_at')->sum('cost'), 'budget' => agency()->setting('ai.monthly_budget')],
            'work' => $numbers->automationRuns(),
        ]);
    }
}
