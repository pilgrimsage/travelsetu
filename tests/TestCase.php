<?php

namespace Tests;

use Carbon\CarbonImmutable;
use Database\Seeders\PlanSeeder;
use DateTimeInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\Support\BuildsAgencies;

abstract class TestCase extends BaseTestCase
{
    use BuildsAgencies, RefreshDatabase;

    protected bool $dropViews = true;

    protected string $seeder = PlanSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 10 February 2027, 11:30 in Kolkata: inside working hours, away from holidays.
        $this->travelTo(CarbonImmutable::parse('2027-02-10 06:00:00', 'UTC'));
        $this->withoutVite();

        // Models store times in UTC by themselves. A query has to be given UTC, or it is hours off.
        DB::listen(function (QueryExecuted $query) {
            foreach ($query->bindings as $value) {
                if ($value instanceof DateTimeInterface && $value->getOffset() !== 0) {
                    throw new LogicException("Local time in a query: {$query->sql}");
                }
            }
        });

        // A test must never reach another company's servers.
        Http::preventStrayRequests();
        Storage::fake('public');
        Storage::fake(config('travelsetu.private_disk'));
    }

    /** The app forgets the agency after every request. The test goes on in its own. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $agency = $this->tenancy()->agency();
        $response = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        if ($agency !== null) {
            $this->enter($agency);
        }

        return $response;
    }
}
