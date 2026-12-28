<?php

namespace App\Providers;

use App\Models\Agency;
use App\Models\User;
use App\Services\Calls\SandboxVoiceCaller;
use App\Services\Calls\VoiceCaller;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TenantContext::class);
        $this->app->bind(VoiceCaller::class, SandboxVoiceCaller::class);

        // Used by every tenant migration: an agency_id with a foreign key.
        Blueprint::macro('agency', function () {
            /** @var Blueprint $this */
            return $this->foreignId('agency_id')->index()->constrained()->cascadeOnDelete();
        });
    }

    public function boot(): void
    {
        DB::prohibitDestructiveCommands($this->app->isProduction());
        Date::use(CarbonImmutable::class);
        Model::shouldBeStrict(! $this->app->isProduction());
        Password::defaults(fn () => $this->app->isProduction() ? Password::min(10)->letters()->numbers()->uncompromised() : Password::min(8));

        if ($this->app->isProduction()) {
            URL::forceHttps();
        }

        // can('page', ['leads', 2]) asks for maker rights on the Leads page.
        Gate::define('page', fn (User $user, string $page, int $level = 1) => $user->accessLevel($page)->value >= $level);
        Gate::define('platform', fn (User $user) => $user->is_platform_admin);

        // "composer dev" starts these next to the web server and Vite.
        DevCommands::artisan('queue:listen --queue=messages,schedule,default --tries=1 --timeout=0', 'queue');
        DevCommands::artisan('schedule:work', 'schedule');

        $this->keepTenantOnQueuedJobs();
        $this->limitPublicTraffic();
    }

    /**
     * A job runs for the agency that dispatched it. The id travels in the
     * payload and is set before the job is unserialized, so models inside the
     * job can be loaded through the correct agency views.
     */
    private function keepTenantOnQueuedJobs(): void
    {
        $context = $this->app->make(TenantContext::class);

        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) use ($context) {
            // Always, so a kept-open connection never starts with the last request's agency.
            if (in_array($event->connection->getDriverName(), ['mysql', 'mariadb'], true)) {
                $context->apply();
            }
        });

        Queue::createPayloadUsing(fn () => ['agency_id' => $context->id()]);

        Event::listen(JobProcessing::class, function (JobProcessing $event) use ($context) {
            $agencyId = $event->job->payload()['agency_id'] ?? null;
            $context->push($agencyId ? Agency::query()->find($agencyId) : null);
        });
        Event::listen([JobProcessed::class, JobExceptionOccurred::class], fn () => $context->pop());
    }

    private function limitPublicTraffic(): void
    {
        // Many phones share one address on a mobile network, so one page has the tighter limit.
        RateLimiter::for('public', fn (Request $request) => [Limit::perMinute(60)->by($request->ip().'|'.$request->path()), Limit::perMinute(300)->by($request->ip())]);
        RateLimiter::for('public-write', fn (Request $request) => [Limit::perMinute(10)->by($request->ip().'|'.$request->path()), Limit::perMinute(60)->by($request->ip())]);
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(600)->by($request->ip()));
        RateLimiter::for('ai', fn (Request $request) => Limit::perMinute(30)->by((string) $request->user()?->id));
    }
}
