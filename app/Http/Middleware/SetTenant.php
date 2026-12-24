<?php

namespace App\Http\Middleware;

use App\Models\Agency;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Points the request at the signed-in person's agency. Runs before route model
 * binding, so a record from another agency is simply "not found".
 */
class SetTenant
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->agency_id === null) {
            abort_if($user === null, 401);

            return redirect()->route('platform.home');
        }

        $agency = Agency::query()->with('plan')->find($user->agency_id);

        if ($agency === null || ! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect()->route('login');
        }

        $this->context->set($agency);

        if ($user->last_seen_at === null || $user->last_seen_at->lt(now()->subMinutes(5))) {
            $user->timestamps = false;
            $user->forceFill(['last_seen_at' => now()])->saveQuietly();
            $user->timestamps = true;
        }

        return $next($request);
    }
}
