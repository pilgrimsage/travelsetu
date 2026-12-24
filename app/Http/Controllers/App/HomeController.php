<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Where people land after signing in: the first page their role can open.
 */
class HomeController extends Controller
{
    private const ORDER = [
        'dashboard' => 'dashboard', 'leads' => 'leads.index', 'inbox' => 'inbox', 'pipeline' => 'pipeline', 'bookings' => 'bookings.index',
        'payments' => 'payments.index', 'marketing' => 'marketing.index', 'teamspace' => 'team-space', 'reports' => 'reports',
    ];

    public function __invoke(Request $request, TenantContext $context): RedirectResponse
    {
        $user = $request->user();

        if ($user->agency_id === null) {
            return $user->is_platform_admin ? redirect()->route('platform.home') : redirect()->route('landing');
        }

        // Roles belong to an agency, so the agency has to be set to read them.
        $rights = $context->run($user->agency_id, fn () => $user->allRights());

        foreach (self::ORDER as $page => $route) {
            if (($rights[$page] ?? 0) > 0) {
                return redirect()->route($route);
            }
        }

        return redirect()->route('account.show');
    }
}
