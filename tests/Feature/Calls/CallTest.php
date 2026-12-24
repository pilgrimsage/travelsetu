<?php

namespace Tests\Feature\Calls;

use App\Exceptions\UserFacing;
use App\Models\Call;
use App\Models\LeadEvent;
use App\Services\Calls\CallDesk;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Calls by people and by AI. */
class CallTest extends TestCase
{
    private CallDesk $desk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->desk = app(CallDesk::class);
    }

    private function at(string $local): CarbonImmutable
    {
        return agency()->localTime($local);
    }

    public function test_ai_only_calls_by_day(): void
    {
        $lead = $this->lead();
        foreach (['2027-02-11 09:30', '2027-02-11 19:00', '2027-02-11 23:00'] as $time) {
            try {
                $this->desk->schedule($lead, $this->at($time), ['by' => 'ai', 'aim' => 'Share the quote']);
                $this->fail("AI may call at {$time}.");
            } catch (UserFacing) {
                $this->addToAssertionCount(1);
            }
        }
        $call = $this->desk->schedule($lead, $this->at('2027-02-11 10:00'), ['by' => 'ai', 'aim' => 'Share the quote']);

        $this->travelTo($this->at('2027-02-11 09:59'));
        $this->assertSame(0, $this->desk->placeDue());
        // The server was down until the evening: nobody is called at night.
        $this->travelTo($this->at('2027-02-11 20:30'));
        $this->assertSame(0, $this->desk->placeDue());
        $this->travelTo($this->at('2027-02-12 10:01'));
        $this->assertSame(1, $this->desk->placeDue());
        $this->assertSame('done', $call->fresh()->status);
        $this->assertSame(0, $this->desk->placeDue());
    }

    public function test_ai_never_calls_someone_who_switched_it_off(): void
    {
        $lead = $this->lead();
        $call = $this->desk->schedule($lead, $this->at('2027-02-10 15:00'), ['by' => 'ai', 'aim' => 'Just check in']);
        $lead->update(['automation' => ['paused' => true] + ($lead->automation ?? [])]);
        $this->travelTo($this->at('2027-02-10 15:01'));
        $this->desk->placeDue();
        $this->assertSame('cancelled', $call->fresh()->status);
    }

    public function test_without_a_yes_to_recording_only_the_outcome_is_kept(): void
    {
        $call = $this->desk->schedule($this->lead(), $this->at('2027-02-10 15:00'), ['by' => 'ai', 'aim' => 'Just check in']);
        $this->desk->finish($call, ['consent_given' => false, 'outcome' => 'connected', 'interest' => 'warm', 'duration_seconds' => 60, 'brief' => 'They told me a secret', 'transcript' => [['who' => 'them', 'text' => 'A secret']], 'recording_path' => 'x.mp3']);
        $call = Call::query()->findOrFail($call->id);
        $this->assertSame(['connected', null, null], [$call->outcome, $call->recording_path, $call->brief]);
        $this->assertSame([], $call->transcript ?? []);
    }

    public function test_old_recordings_are_forgotten_and_the_summary_stays(): void
    {
        $disk = Storage::disk(config('travelsetu.private_disk'));
        $disk->put('calls/a.mp3', 'sound');
        $call = $this->desk->schedule($this->lead(), $this->at('2027-02-10 15:00'), ['by' => 'ai', 'aim' => 'Just check in']);
        $this->desk->finish($call, ['consent_given' => true, 'outcome' => 'connected', 'brief' => 'Wants Bhutan', 'transcript' => [['who' => 'them', 'text' => 'Hello']], 'recording_path' => 'calls/a.mp3', 'started_at' => now()]);

        $this->travel(89)->days();
        $this->assertSame(0, $this->desk->forgetOld());
        $this->travel(2)->days();
        $this->assertSame(1, $this->desk->forgetOld());
        $disk->assertMissing('calls/a.mp3');
        $call = Call::query()->findOrFail($call->id);
        $this->assertSame([null, [], 'Wants Bhutan'], [$call->recording_path, $call->transcript, $call->brief]);
    }

    public function test_a_person_writes_down_a_call_once(): void
    {
        $lead = $this->lead();
        $this->actingAs($by = $this->member());
        $planned = $this->desk->schedule($lead, $this->at('2027-02-10 15:00'), ['by' => 'human', 'aim' => 'Close the booking', 'user_id' => $by->id]);
        $this->desk->log($lead, ['outcome' => 'connected', 'interest' => 'hot', 'brief' => 'Will pay on Friday'], $by, $planned);
        $this->assertSame(['done', $by->id], [$planned->fresh()->status, $planned->fresh()->user_id]);
        $this->assertTrue(LeadEvent::query()->where('lead_id', $lead->id)->where('kind', 'call')->exists());
        $this->expectException(UserFacing::class);
        $this->desk->log($lead, ['outcome' => 'connected'], $by, $planned->fresh());
    }

    public function test_ai_calls_are_part_of_growth(): void
    {
        $this->onPlan('starter');
        $lead = $this->lead();
        $this->desk->schedule($lead, $this->at('2027-02-10 15:00'), ['by' => 'human', 'aim' => 'Just check in']);
        $this->expectException(UserFacing::class);
        $this->desk->schedule($lead, $this->at('2027-02-10 15:00'), ['by' => 'ai', 'aim' => 'Just check in']);
    }
}
