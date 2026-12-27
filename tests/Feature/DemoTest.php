<?php

namespace Tests\Feature;

use App\Models\AftersalesRule;
use App\Models\Agency;
use App\Models\Appointment;
use App\Models\BankAccount;
use App\Models\BusinessDocument;
use App\Models\Call;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\ItineraryTemplate;
use App\Models\ItineraryVersion;
use App\Models\Lead;
use App\Models\Paper;
use App\Models\Review;
use App\Models\TravellerDocument;
use App\Models\Trip;
use App\Models\TripFile;
use App\Models\User;
use App\Support\Tenancy\Rls;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * The slow one: loads the sample agency and opens every page there is, for the
 * owner, for a sales agent and for a traveller. A page that is added later is
 * opened too, and fails here when nobody said what to open it with.
 */
#[Group('slow')]
class DemoTest extends TestCase
{
    /** Pages that need something this test can't have. Each has a test of its own. */
    private const ELSEWHERE = [
        'verification.verify', 'verification.notice', 'invitation.show', 'password.reset', 'password.request', 'password.confirm', 'password.confirmation', 'login', 'register', 'home',
        'two-factor.login', 'two-factor.qr-code', 'two-factor.recovery-codes', 'two-factor.secret-key', 'storage.local', 'calls.recording', 'inbox.file', 'public.attachment', 'billing.invoice', 'payments.agreements.show', 'billing.sandbox', 'billing.data', 'public.pay.sandbox',
    ];

    public function test_every_page_opens_with_the_sample_agency(): void
    {
        $this->travelTo('2026-12-23 08:00:00');
        $this->seed(DemoSeeder::class);
        $agency = Agency::query()->where('slug', 'dasu-holidays')->sole();
        $this->enter($agency);
        $this->assertSame([], $this->problems('platform.', $this->tenancy()->system(fn () => User::query()->withoutGlobalScopes()->where('is_platform_admin', true)->firstOrFail())));

        $this->enter($agency);
        $this->assertSame([], $this->problems('', $this->owner()));
        $sara = User::query()->with('role')->whereHas('role', fn ($q) => $q->where('key', 'sales_agent'))->firstOrFail();
        $this->assertSame([], $this->problems('', $sara, [200, 302, 403, 404, 204], ways: 4));
        auth()->logout();
        $this->assertSame([], $this->problems('public.', null, [200, 302]));

        foreach (['minutes', 'hourly'] as $work) {
            $this->artisan('agencies:run', ['work' => $work])->assertSuccessful();
        }
        if (DB::getDriverName() === 'mysql') {
            // This test runs with the migration owner. IsolationTest checks that the command rejects it.
            $this->assertSame([], Rls::unprotected());
            $this->assertTrue(Rls::roleBypasses());
        } else {
            $this->artisan('tenancy:check')->assertSuccessful();
        }
    }

    /** @return array<string, int|string> page => what went wrong */
    private function problems(string $prefix, ?User $user, array $fine = [200, 302, 204], int $ways = 100): array
    {
        $problems = [];
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            $isMine = $prefix === '' ? ! str_starts_with($name, 'platform.') && ! str_starts_with($name, 'public.') : str_starts_with($name, $prefix);
            if ($name === '' || ! $isMine || ! in_array('GET', $route->methods(), true) || in_array($name, self::ELSEWHERE, true) || str_starts_with($name, 'webhooks.')) {
                continue;
            }
            foreach (array_slice($this->openWith($name, $route->parameterNames()), 0, $ways) as $parameters) {
                if ($parameters === null) {
                    $problems[$name] = 'Say in openWith() what to open this page with.';

                    continue;
                }
                $user && $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->getTimestamp()]);
                $url = in_array($name, ['public.paper', 'public.file'], true) ? url()->signedRoute($name, $parameters) : route($name, $parameters);
                $response = $this->get($url);
                if (! in_array($response->getStatusCode(), $fine, true)) {
                    $problems["{$name} ".json_encode($parameters)] = $response->getStatusCode().' '.mb_substr((string) $response->exception?->getMessage(), 0, 160);
                }
            }
        }

        return $problems;
    }

    /** @return array<int, ?array<string, mixed>> each way to open the page */
    private function openWith(string $name, array $needs): array
    {
        $trip = fn (string $has) => Trip::query()->whereHas($has)->value('id');
        $agency = agency()?->id;
        $ways = match ($name) {
            'settings.show' => array_map(fn ($tab) => ['tab' => $tab], ['connections', 'marketing', 'ads', 'booking', 'pricing', 'itinerary', 'automations', 'ai', 'team', 'plan', 'other']),
            'account.show' => array_map(fn ($tab) => ['tab' => $tab], ['profile', 'business', 'card', 'legal', 'payouts']),
            'reports' => array_map(fn ($tab) => ['tab' => $tab], ['overview', 'customers', 'sales', 'leads', 'team', 'profit', 'custom', 'everyone']),
            'payments.index' => array_map(fn ($view) => ['view' => $view], ['schedule', 'invoices', 'received']),
            'leads.show' => Lead::query()->whereRaw('id % 3 = 0')->orderBy('id')->pluck('id')->map(fn ($id) => ['lead' => $id])->all(),
            'inbox' => Lead::query()->has('conversations')->orderBy('id')->limit(15)->pluck('id')->map(fn ($id) => ['lead' => $id])->all(),
            'leads.proof' => [['lead' => Lead::query()->has('trips')->value('id')]],
            'customers.show' => Customer::query()->whereRaw('id % 5 = 0')->pluck('id')->map(fn ($id) => ['customer' => $id])->all(),
            'bookings.show', 'payments.show', 'documents.show' => Trip::query()->orderBy('id')->pluck('id')->map(fn ($id) => ['trip' => $id])->all(),
            'payments.statement' => [['trip' => $trip('invoices')]],
            'bookings.files.show' => TripFile::query()->limit(3)->get()->map(fn (TripFile $f) => ['trip' => $f->trip_id, 'file' => $f->id])->all(),
            'documents.file' => TravellerDocument::query()->whereNotNull('path')->with('traveller')->limit(3)->get()->map(fn (TravellerDocument $d) => ['trip' => $d->traveller->trip_id, 'document' => $d->id])->all(),
            'payments.papers.show' => Paper::query()->limit(5)->pluck('id')->map(fn ($id) => ['paper' => $id])->all(),
            'itineraries.show' => ItineraryVersion::query()->orderBy('id')->limit(12)->pluck('id')->map(fn ($id) => ['version' => $id])->all(),
            'itineraries.download' => [['version' => $v = ItineraryVersion::query()->latest('id')->value('id'), 'format' => 'pdf'], ['version' => $v, 'format' => 'word'], ['version' => $v, 'format' => 'excel']],
            'itineraries.templates.edit' => ItineraryTemplate::query()->pluck('id')->map(fn ($id) => ['template' => $id])->all(),
            'itineraries.templates.download' => [['template' => ItineraryTemplate::query()->value('id'), 'format' => 'pdf']],
            'calls.show' => Call::query()->limit(6)->pluck('id')->map(fn ($id) => ['call' => $id])->all(),
            'marketing.show', 'marketing.edit' => Campaign::query()->pluck('id')->map(fn ($id) => ['campaign' => $id])->all(),
            'aftersales.show' => AftersalesRule::query()->pluck('id')->map(fn ($id) => ['rule' => $id])->all(),
            'account.banks.show' => [['bank' => BankAccount::query()->value('id')]],
            'account.documents.show' => [['document' => BusinessDocument::query()->value('id')]],
            'settings.team.show' => User::query()->pluck('id')->map(fn ($id) => ['user' => $id])->all(),
            'reports.export' => [['kind' => 'leads']],
            'feedback.audience' => [['group' => 'promoters', 'for' => 'meta']],
            'aftersales.create' => [[]],
            'platform.agencies.show' => Agency::query()->pluck('id')->map(fn ($id) => ['agency' => $id])->all(),
            'public.appointment' => Appointment::query()->pluck('token')->map(fn ($token) => ['token' => $token])->all(),
            'public.booking', 'public.enquiry' => [['key' => agency()->form_key], ['key' => agency()->form_key, 'embed' => 1]],
            'public.card', 'public.card.contact' => [['slug' => agency()->slug]],
            'public.file' => TripFile::query()->limit(1)->pluck('id')->map(fn ($id) => ['agency' => $agency, 'file' => $id])->all(),
            'public.paper' => Paper::query()->limit(1)->pluck('id')->map(fn ($id) => ['agency' => $agency, 'paper' => $id])->all(),
            'public.itinerary', 'public.itinerary.pdf' => ItineraryVersion::query()->where('status', 'sent')->limit(4)->pluck('token')->map(fn ($token) => ['token' => $token])->all(),
            'public.pay' => Invoice::query()->pluck('token')->map(fn ($token) => ['token' => $token])->all(),
            'public.trip' => Trip::query()->pluck('portal_token')->map(fn ($token) => ['token' => $token])->all(),
            'public.review' => Review::query()->limit(8)->pluck('token')->map(fn ($token) => ['token' => $token])->all(),
            'public.document' => BusinessDocument::query()->whereNotNull('share_token')->limit(1)->pluck('share_token')->map(fn ($token) => ['token' => $token])->all(),
            default => [$needs === [] ? [] : null],
        };

        return $ways === [] ? [null] : $ways;
    }
}
