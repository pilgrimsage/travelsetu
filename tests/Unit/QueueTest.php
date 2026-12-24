<?php

namespace Tests\Unit;

use Illuminate\Queue\Attributes\Timeout;
use ReflectionClass;
use Tests\TestCase;

class QueueTest extends TestCase
{
    /** Otherwise a second worker starts a job that is still running, and a traveller gets the same message twice. */
    public function test_a_job_is_only_given_out_again_after_its_time_is_up(): void
    {
        foreach (glob(app_path('Jobs/*.php')) as $file) {
            $job = new ReflectionClass('App\\Jobs\\'.basename($file, '.php'));
            $limit = $job->getAttributes(Timeout::class)[0] ?? null;

            $this->assertNotNull($limit, "{$job->getShortName()} has no time limit.");
            foreach (['database', 'redis'] as $connection) {
                $this->assertGreaterThan($limit->getArguments()[0], config("queue.connections.{$connection}.retry_after"), $job->getShortName());
            }
        }
    }
}
