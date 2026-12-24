<?php

namespace App\Http\Middleware;

use App\Enums\AccessLevel;
use App\Enums\Page;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route guard for role rights: page:leads,maker. Several pages can be given as
 * page:leads|inbox,viewer and one of them is enough.
 */
class RequirePage
{
    public function handle(Request $request, Closure $next, string $pages, string $level = 'viewer'): Response
    {
        $needed = AccessLevel::fromName($level);

        foreach (explode('|', $pages) as $page) {
            if ($request->user()->accessLevel(Page::from($page))->value >= $needed->value) {
                return $next($request);
            }
        }

        abort(403, $needed === AccessLevel::Viewer
            ? 'Your role does not include this page. Ask the agency owner for access.'
            : 'Your role can look at this page but not do this. Ask the agency owner for more access.');
    }
}
