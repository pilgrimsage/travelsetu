<?php

namespace Tests\Feature\Website;

use App\Models\Appointment;
use App\Models\Lead;
use App\Models\Message;
use App\Services\Calendar\SlotFinder;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** Travellers pick a time for a call. */
class AppointmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->practise('whatsapp');
    }

    private function book(string $at, array $data = [])
    {
        return $this->postJson(route('public.booking.store', agency()->form_key), $data + ['kind' => 'whatsapp_call', 'at' => $at, 'name' => 'Rohit Das', 'phone' => '+91 55500 91919', 'consent' => true]);
    }

    private function free(): CarbonImmutable
    {
        return app(SlotFinder::class)->free(1, CarbonImmutable::parse('2027-02-11 05:30:00'))->first();
    }

    public function test_a_free_time_becomes_an_appointment_and_a_lead(): void
    {
        $slot = $this->free();
        $url = $this->book($slot->toIso8601String())->assertOk()->json('url');

        $appointment = Appointment::query()->sole();
        $this->assertSame(['confirmed', $slot->getTimestamp()], [$appointment->status, $appointment->starts_at->getTimestamp()]);
        $this->assertSame(route('public.appointment', $appointment->token), $url);
        $this->assertSame('Rohit Das', Lead::query()->sole()->name);
        $this->assertStringContainsString('your WhatsApp call is booked for', Message::query()->where('direction', 'out')->sole()->body);
    }

    public function test_one_time_is_given_once(): void
    {
        $at = $this->free()->toIso8601String();
        $this->book($at)->assertOk();
        $this->book($at, ['phone' => '+91 55500 92929'])->assertUnprocessable();
        $this->assertSame(1, Appointment::query()->count());
    }

    public function test_only_times_on_offer_can_be_booked(): void
    {
        foreach (['2027-02-11T22:00:00+05:30', '2027-02-11T11:07:00+05:30', '2027-02-09T11:00:00+05:30', '2029-02-11T11:00:00+05:30'] as $at) {
            $this->book($at)->assertUnprocessable();
        }
        $slot = $this->free();
        agency()->putSettings(['booking' => ['closed_dates' => [$slot->toDateString()]]]);
        $this->book($slot->toIso8601String())->assertUnprocessable();
        $this->assertSame(0, Appointment::query()->count());
    }

    public function test_the_traveller_moves_and_cancels(): void
    {
        $this->book($this->free()->toIso8601String());
        $appointment = Appointment::query()->sole();
        $page = route('public.appointment', $appointment->token);
        $this->get($page)->assertOk()->assertInertia(fn ($p) => $p->where('canChange', true));

        $other = app(SlotFinder::class)->free(1, CarbonImmutable::parse('2027-02-12 07:00:00'))->first();
        $this->post(route('public.appointment.update', $appointment->token), ['do' => 'move', 'at' => $other->toIso8601String()])->assertSessionHasNoErrors();
        $this->assertSame($other->getTimestamp(), $appointment->fresh()->starts_at->getTimestamp());

        $this->post(route('public.appointment.update', $appointment->token), ['do' => 'cancel'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $appointment->fresh()->status);
        $this->post(route('public.appointment.update', $appointment->token), ['do' => 'confirm'])->assertSessionHasErrors('form');
    }

    public function test_a_reminder_goes_out_once(): void
    {
        $slot = $this->free();
        $this->book($slot->toIso8601String())->assertOk();
        $before = Message::query()->where('direction', 'out')->count();
        $this->travelTo($slot->utc()->subMinutes(50));
        $this->artisan('agencies:run', ['work' => 'minutes']);
        $this->artisan('agencies:run', ['work' => 'minutes']);
        $this->assertSame($before + 1, Message::query()->where('direction', 'out')->count());
        $this->assertStringContainsString('a reminder of our WhatsApp call today at '.$slot->format('g:i A'), Message::query()->latest('id')->value('body'));
    }

    public function test_the_page_closes_with_the_plan(): void
    {
        agency()->forceFill(['status' => 'suspended'])->save();
        $this->get(route('public.booking', agency()->form_key))->assertInertia(fn ($page) => $page->where('open', false)->where('days', []));
        $this->book($this->free()->toIso8601String())->assertForbidden();
    }
}
