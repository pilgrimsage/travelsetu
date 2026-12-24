<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Inertia\Inertia;
use Inertia\Response;

class LandingController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('public/Landing', [
            'plans' => Plan::query()->where('is_public', true)->orderBy('sort')->get(['code', 'name', 'tagline', 'price_monthly', 'price_yearly', 'currency', 'highlights']),
            'trialDays' => config('travelsetu.trial_days'),
            'taxPercent' => (float) config('travelsetu.billing.tax_percent'),
            'legal' => config('travelsetu.legal'),
            'email' => config('travelsetu.billing.seller.email'),
        ]);
    }
}
