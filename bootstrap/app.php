<?php

use App\Http\Middleware\EnsureAgencyCanWork;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireFeature;
use App\Http\Middleware\RequirePage;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetTenant;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('throttle:webhooks')->group(__DIR__.'/../routes/webhooks.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [HandleInertiaRequests::class], prepend: [SecurityHeaders::class]);
        // Both forms work inside another website, where the browser sends no cookies.
        // They act for nobody who is signed in, so there is nothing to forge.
        $middleware->preventRequestForgery(except: ['f/*', 'book/*', 'card/*/event']);
        $middleware->alias([
            'tenant' => SetTenant::class,
            'working' => EnsureAgencyCanWork::class,
            'page' => RequirePage::class,
            'feature' => RequireFeature::class,
        ]);
        // The agency must be known before records are looked up from the URL.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: SetTenant::class);
        $middleware->redirectUsersTo('/home');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*', 'webhooks/*') || $request->expectsJson());

        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();

            if ($status === 419) {
                return back()->with('error', 'This page was open for too long. Please try again.');
            }
            if ($status === 429 && $request->header('X-Inertia')) {
                return back(303)->with('error', 'That was a bit fast. Please wait a minute and try again.');
            }
            $plain = $request->is('api/*', 'webhooks/*') || ($request->expectsJson() && ! $request->header('X-Inertia'));
            if ($plain || ! in_array($status, [403, 404, 429, 500, 503], true) || ($status >= 500 && config('app.debug'))) {
                return $response;
            }

            return Inertia::render('Error', [
                'status' => $status,
                'message' => $status === 403 && $e->getMessage() !== 'This action is unauthorized.' ? ($e->getMessage() ?: null) : null,
            ])->toResponse($request)->setStatusCode($status);
        });
    })->create();
