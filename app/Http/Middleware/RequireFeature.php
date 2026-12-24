<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route guard for paid features: feature:payments.gateway.
 */
class RequireFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        if (agency()->allows($feature)) {
            return $next($request);
        }

        $message = config("travelsetu.features.{$feature}", 'This').' is not part of your plan yet. You can change your plan in Account, Plan and billing.';
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message], 403);
        }

        return $request->isMethod('GET') ? redirect()->route('billing.show')->with('error', $message) : back(303)->with('error', $message);
    }
}
