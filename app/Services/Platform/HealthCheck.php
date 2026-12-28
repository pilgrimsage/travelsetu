<?php

namespace App\Services\Platform;

use App\Models\Agency;
use App\Models\User;
use App\Support\Tenancy\MySqlTenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Two questions about the installation itself: is it ready for real agencies,
 * and are the scheduler and the queue worker still running? platform:check
 * prints the whole list. The platform overview warns when one has stopped.
 */
class HealthCheck
{
    protected function agenciesAreIsolated(): bool
    {
        return MySqlTenancy::unprotected() === [] && ! MySqlTenancy::roleBypasses();
    }

    /** Timed work runs every five minutes, so after this long something is wrong. */
    private const LATE_AFTER_MINUTES = 15;

    public const OK = 'ok';

    public const FIX = 'fix';

    public const LOOK = 'look';

    /** Called by the scheduler and the worker while they do their work. */
    public function beat(string $program): void
    {
        Cache::forever("platform:{$program}", now()->getTimestamp());
    }

    /** @return array<int, string> What has stopped, in words for a platform admin. */
    public function stopped(): array
    {
        $late = now()->subMinutes(self::LATE_AFTER_MINUTES);
        $told = fn (?CarbonImmutable $at) => $at ? "Last seen {$at->diffForHumans()}." : 'There is no sign of it yet.';
        $scheduler = $this->lastBeat('scheduler');
        $worker = $this->lastBeat('worker');

        if ($scheduler === null || $scheduler->lt($late)) {
            return ["The scheduler is not running, so reminders, follow-ups and bills wait. {$told($scheduler)} Check the cron line of the server."];
        }
        // Without a working agency the worker has had nothing to do yet.
        if (($worker === null || $worker->lt($late)) && Agency::query()->whereIn('status', Agency::WORKING)->exists()) {
            return ["The queue worker is not running, so messages are not going out. {$told($worker)} Start it again on the server."];
        }

        return [];
    }

    /** @return array<int, array{0: string, 1: string}> One of the marks above, and a sentence. */
    public function list(): array
    {
        $razorpay = config('travelsetu.billing.razorpay');
        $seller = config('travelsetu.billing.seller');
        $stopped = $this->stopped();

        return [
            $this->must(app()->isProduction() && ! config('app.debug'), 'The app runs in production mode.', 'Set APP_ENV=production and APP_DEBUG=false.'),
            $this->must(str_starts_with((string) config('app.url'), 'https://') && config('session.secure'), 'The site uses https.', 'Set APP_URL to the https address and SESSION_SECURE_COOKIE=true.'),
            $this->must($this->agenciesAreIsolated(), 'The database keeps agencies apart.', 'The database does not keep agencies apart. Run tenancy:check to see why.'),
            $this->must($stopped === [], 'The scheduler and the queue worker are running.', $stopped[0] ?? ''),
            $this->must(config('queue.default') !== 'sync', 'Jobs run in the background.', 'Set QUEUE_CONNECTION to database or redis.'),
            $this->must(! in_array(config('mail.default'), ['log', 'array'], true) && ! str_ends_with((string) config('mail.from.address'), '@example.com'), 'Emails leave the server.', match (config('mail.default')) {
                'array' => 'Platform email is skipped. Invitations and resets are discarded.',
                'log' => 'Platform email is in testing. Messages go to the local log.',
                default => 'Fill in the MAIL_ settings.',
            }),
            $this->must(config('travelsetu.billing.driver') === 'razorpay' && ! in_array(null, [$razorpay['key'], $razorpay['secret'], $razorpay['webhook_secret']], true), 'Plan bills are paid through Razorpay.', config('travelsetu.billing.driver') === 'skip' ? 'Plan checkout is skipped. Paid plans cannot be purchased.' : 'Set TRAVELSETU_BILLING_MODE=production and configure the Razorpay keys before selling plans.'),
            $this->must(file_exists(public_path('storage')), 'Logos and photos can be shown.', 'Run storage:link.'),
            $this->must(User::query()->where('is_platform_admin', true)->exists(), 'There is a platform admin.', 'Run platform:admin to make one.'),
            $this->must(User::query()->where('email', 'like', '%.example')->doesntExist(), 'There are no sample accounts.', 'The sample agency is in this database, and everybody can read its password. Start with an empty database.'),
            $this->should(User::query()->where('is_platform_admin', true)->whereNull('two_factor_confirmed_at')->doesntExist(), 'Every platform admin signs in with a code.', 'A platform admin has no sign-in code yet. It is switched on under Account.'),
            $this->should(config('travelsetu.verify_email'), 'New owners confirm their email.', 'New owners do not confirm their email. Enable TRAVELSETU_VERIFY_EMAIL and turn off TRAVELSETU_SKIP_EMAIL_VERIFICATION.'),
            $this->should(config('travelsetu.private_disk') !== 'local', 'Uploads are kept outside this server.', 'Uploads are kept on this server only, in storage/app/private. Back that folder up, or set TRAVELSETU_PRIVATE_DISK=s3.'),
            $this->should($seller['address'] && $seller['email'], 'Your company is printed on the plan bills.', 'Plan bills have no address or email of your company. Fill in the TRAVELSETU_COMPANY_ settings.'),
            $this->should(config('travelsetu.legal.terms') && config('travelsetu.legal.privacy'), 'Your terms and privacy pages are linked.', 'Sign-up shows no terms and no privacy page. Set TRAVELSETU_TERMS_URL and TRAVELSETU_PRIVACY_URL.'),
        ];
    }

    private function lastBeat(string $program): ?CarbonImmutable
    {
        $at = Cache::get("platform:{$program}");

        return $at ? CarbonImmutable::createFromTimestamp($at) : null;
    }

    private function must(mixed $isFine, string $fine, string $otherwise): array
    {
        return $isFine ? [self::OK, $fine] : [self::FIX, $otherwise];
    }

    private function should(mixed $isFine, string $fine, string $otherwise): array
    {
        return $isFine ? [self::OK, $fine] : [self::LOOK, $otherwise];
    }
}
