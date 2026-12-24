<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends people of a suspended or cancelled agency to the billing page.
 */
class EnsureAgencyCanWork
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! agency()->canWork()) {
            return redirect()->route('billing.show')->with('error', agency()->suspended_reason ?: 'Your plan has ended. Choose a plan to continue. Your data is safe.');
        }

        return $next($request);
    }
}
