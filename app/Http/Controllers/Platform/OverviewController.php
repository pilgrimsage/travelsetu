<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\HealthCheck;
use App\Services\Platform\PlatformNumbers;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends Controller
{
    public function __invoke(PlatformNumbers $numbers, HealthCheck $health): Response
    {
        return Inertia::render('platform/Overview', $numbers->overview() + ['stopped' => $health->stopped()]);
    }
}
