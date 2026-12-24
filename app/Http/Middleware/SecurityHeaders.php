<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Headers every page gets. Also clears the current agency when the request is
 * over, which matters on servers that keep the database connection open.
 */
class SecurityHeaders
{
    /** An agency may show these two inside its own website. */
    private const EMBEDDABLE = ['public.enquiry', 'public.booking'];

    /** These may be found in a search engine. Every other public link is private. */
    private const FINDABLE = ['landing', 'login', 'register', 'public.card', ...self::EMBEDDABLE];

    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        // Other websites never see the private part of a link.
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        if (! $request->routeIs(...self::EMBEDDABLE)) {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        }
        if (! $request->routeIs(...self::FINDABLE)) {
            $response->headers->set('X-Robots-Tag', 'noindex');
        }

        return $response;
    }

    public function terminate(): void
    {
        if ($this->context->id() !== null) {
            $this->context->forget();
        }
    }
}
