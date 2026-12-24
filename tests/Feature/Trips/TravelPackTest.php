<?php

namespace Tests\Feature\Trips;

use App\Enums\Channel;
use App\Enums\DocumentType;
use App\Enums\TripStatus;
use App\Mail\TripDetailsMail;
use App\Models\Conversation;
use App\Models\Trip;
use App\Services\Payments\Cashier;
use App\Services\Trips\SupplierDesk;
use App\Services\Trips\TravellerPapers;
use App\Services\Trips\TravelPack;
use App\Services\Trips\TripDesk;
use App\Services\Trips\TripReadiness;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** What must be right before anybody goes to the airport. */
class TravelPackTest extends TestCase
{
    private TripReadiness $readiness;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->practise('whatsapp', 'email');
        $this->readiness = app(TripReadiness::class);
    }

    /** Bali needs a passport and a visa. */
    private function bali(array $data = []): Trip
    {
        return $this->bookedTrip($data + ['title' => 'Bali, six nights', 'adults' => 1, 'nights' => 6], $this->lead(['destination' => 'Bali', 'email' => 'priya@example.com']));
    }

    private function paper(Trip $trip, string $type, array $data = []): void
    {
        app(TravellerPapers::class)->save($trip, $trip->travellers()->first(), DocumentType::from($type), $data + ['status' => 'received']);
    }

    /** @return array<int, string> */
    private function stops(Trip $trip): array
    {
        return collect($this->readiness->for(Trip::query()->findOrFail($trip->id))['checks'])->where('level', 'stop')->pluck('title')->values()->all();
    }

    public function test_the_place_decides_which_papers_are_asked(): void
    {
        $this->assertSame(['voter_id', 'photo'], $this->bookedTrip()->document_rules['required']);
        $this->assertSame(['passport', 'photo', 'visa'], $this->bali()->document_rules['required']);
        $this->assertSame(['aadhaar', 'photo'], $this->bookedTrip(lead: $this->lead(['destination' => 'Kerala']))->document_rules['required']);
    }

    public function test_a_ticket_with_another_name_stops_the_pack(): void
    {
        $trip = $this->bali();
        $this->paper($trip, 'passport', ['name_on_document' => 'PRIYA K NAIR', 'expires_on' => '2030-01-01']);
        $trip->travellers()->first()->update(['ticket_name' => 'Priya Nair']);
        $this->assertSame(['Name does not match'], $this->stops($trip));

        $trip->travellers()->first()->update(['ticket_name' => 'Ms. Priya K. Nair']);
        $this->assertSame([], $this->stops($trip), 'Titles, dots and capitals do not matter.');
    }

    public function test_a_passport_needs_six_months(): void
    {
        $trip = $this->bali();
        $this->paper($trip, 'passport', ['expires_on' => '2027-09-30']);
        $this->assertSame(['Passport expires too soon'], $this->stops($trip));
        $this->paper($trip, 'passport', ['expires_on' => '2027-10-25']);
        $this->assertSame([], $this->stops($trip));
    }

    public function test_a_missing_visa_warns_first_and_stops_close_to_departure(): void
    {
        $trip = $this->bali();
        $this->assertSame([], $this->stops($trip));
        $this->travelTo('2027-03-25 06:00:00');
        $this->assertSame(['Visa not issued'], $this->stops($trip));
        $this->paper($trip, 'visa');
        $this->assertSame([], $this->stops($trip));
    }

    public function test_a_blocked_pack_cannot_leave(): void
    {
        $trip = $this->bali();
        $this->paper($trip, 'passport', ['expires_on' => '2027-05-01']);
        $this->actingAs($this->owner());
        $this->post(route('documents.approve', $trip))->assertSessionHasErrors('form');
        $trip->update(['pack_approved_at' => now()]);
        $this->post(route('documents.send', $trip), ['channel' => 'whatsapp'])->assertSessionHasErrors('form');
        $this->assertNull($trip->fresh()->pack_sent_at);
    }

    public function test_the_pack_is_approved_and_sent_with_a_record(): void
    {
        $trip = $this->bali();
        app(Cashier::class)->record($trip->invoices()->where('kind', 'advance')->sole(), 25200, 'upi');
        $this->actingAs($this->owner());
        $this->post(route('documents.send', $trip), ['channel' => 'whatsapp'])->assertSessionHasErrors(['form' => 'Approve the pack first, then send it.']);
        $this->post(route('documents.approve', $trip))->assertSessionHasNoErrors();
        $this->post(route('documents.send', $trip), ['channel' => 'whatsapp'])->assertSessionHasNoErrors();

        $delivery = $trip->deliveries()->latest('id')->first();
        $this->assertSame(['pack', 'whatsapp'], [$delivery->kind, $delivery->channel]);
        $this->assertStringContainsString('Booking voucher', implode(' ', $delivery->items));
        $this->assertSame('delivered', $this->readiness->for($trip->fresh())['state']);
    }

    public function test_the_missing_list_names_each_person_and_paper(): void
    {
        $trip = $this->bali(['adults' => 2]);
        $trip->travellers()->create(['name' => 'Arun Nair']);
        $this->paper($trip, 'passport', ['expires_on' => '2031-01-01']);
        $delivery = app(TravelPack::class)->askForMissing(Trip::query()->with(['customer', 'lead'])->findOrFail($trip->id));

        $this->assertStringContainsString("- Passport for Arun Nair\n- ", $delivery->message);
        $this->assertStringContainsString('for Priya Nair, Arun Nair', $delivery->message);
        $this->assertStringContainsString(route('public.trip', $trip->portal_token), $delivery->message);
    }

    public function test_the_trip_is_ready_when_every_supplier_said_yes(): void
    {
        $trip = $this->bookedTrip();
        app(Cashier::class)->record($trip->invoices()->where('kind', 'advance')->sole(), 25200, 'upi');
        $trip->refresh();
        $desk = app(TripDesk::class);
        $items = $trip->items()->get();
        foreach ($items as $i => $item) {
            $this->assertSame(TripStatus::Preparing, $trip->fresh()->status);
            $desk->saveItem($trip, ['status' => 'confirmed', 'reference' => "REF{$i}"], $item);
        }
        $this->assertSame(TripStatus::Ready, $trip->fresh()->status);
        $desk->saveItem($trip->fresh(), ['status' => 'pending'], $items->first());
        $this->assertSame(TripStatus::Preparing, $trip->fresh()->status);
    }

    public function test_the_trip_moves_along_with_the_calendar(): void
    {
        $trip = $this->bookedTrip();
        app(Cashier::class)->record($trip->invoices()->where('kind', 'advance')->sole(), 25200, 'upi');
        $this->travelTo('2027-04-20 06:00:00');
        app(TripDesk::class)->moveByDate();
        $this->assertSame(TripStatus::Travelling, $trip->fresh()->status);
        $this->travelTo('2027-04-26 06:00:00');
        app(TripDesk::class)->moveByDate();
        $this->assertSame(TripStatus::Completed, $trip->fresh()->status);
    }

    public function test_a_supplier_never_learns_the_selling_price(): void
    {
        $trip = $this->bookedTrip();
        $item = $trip->items()->first();
        $item->update(['vendor' => 'Hotel Druk', 'vendor_email' => 'stay@druk.example', 'cost' => 12345, 'sell' => 23456]);
        $message = app(SupplierDesk::class)->ask($item->load('trip.customer'), null, $this->owner());

        $this->assertStringNotContainsString('12345', $message->body);
        $this->assertStringNotContainsString('23456', $message->body);
        $this->assertSame('requested', $item->fresh()->status);
        $this->assertSame('supplier', Conversation::query()->where('external_id', 'stay@druk.example')->sole()->kind);
    }

    public function test_details_go_to_a_driver_by_email(): void
    {
        Mail::fake();
        $trip = $this->bookedTrip();
        $this->actingAs($this->owner())->post(route('bookings.send', $trip), ['audience' => 'other', 'email' => 'driver@example.com', 'message' => 'Pick up at 9.'])->assertSessionHasNoErrors();
        Mail::assertQueued(TripDetailsMail::class, 'driver@example.com');
        $this->assertSame('driver@example.com', $trip->deliveries()->sole()->recipient);
    }

    public function test_opening_an_identity_paper_is_written_down(): void
    {
        $trip = $this->bali();
        app(TravellerPapers::class)->save($trip, $trip->travellers()->first(), DocumentType::Passport, ['status' => 'received'], UploadedFile::fake()->image('p.jpg'));
        $paper = $trip->travellers()->first()->documents()->sole();
        $this->actingAs($this->personWith('documents', 1))->get(route('documents.file', [$trip, $paper]))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertDatabaseHas('activity_logs', ['action' => 'document.opened', 'agency_id' => agency()->id]);
        $this->actingAs($this->personWith('bookings', 3))->get(route('documents.file', [$trip, $paper]))->assertForbidden();
    }

    public function test_the_pack_can_go_by_email(): void
    {
        $trip = $this->bali();
        app(TravelPack::class)->approve($trip, $this->owner());
        $delivery = app(TravelPack::class)->sendPack($trip->fresh(['customer', 'lead']), Channel::Email, 'All set.', $this->owner());
        $this->assertSame('email', $delivery->channel);
    }
}
