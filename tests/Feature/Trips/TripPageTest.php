<?php

namespace Tests\Feature\Trips;

use App\Models\ItineraryVersion;
use App\Models\Trip;
use App\Models\TripFile;
use App\Services\Payments\Cashier;
use App\Services\Trips\TravelPack;
use App\Services\Trips\TripDesk;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The traveller's own page: a private link plus a one-time code. */
class TripPageTest extends TestCase
{
    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();
        config(['travelsetu.sandbox_tools' => true]);
        $this->agency();
        $this->practise('whatsapp', 'email');
        $this->trip = $this->bookedTrip();
    }

    private function page(string $name = 'public.trip'): string
    {
        return route($name, $this->trip->portal_token);
    }

    private function code(): string
    {
        return $this->post($this->page('public.trip.code'))->assertSessionHasNoErrors()->getSession()->get('data')['code'];
    }

    private function open(): void
    {
        $this->post($this->page('public.trip.verify'), ['code' => $this->code()])->assertRedirect($this->page());
    }

    public function test_the_link_alone_shows_nothing(): void
    {
        $this->get($this->page())->assertOk()->assertInertia(fn ($page) => $page->where('trip', null))->assertDontSee('Priya Nair');
        $this->get(route('public.trip', 'wrong'))->assertNotFound();
    }

    public function test_the_code_opens_the_page_and_works_once(): void
    {
        $code = $this->code();
        $this->post($this->page('public.trip.verify'), ['code' => $code])->assertRedirect($this->page());
        $this->get($this->page())->assertInertia(fn ($page) => $page->where('trip.title', 'Bhutan, five nights')->where('preview', false));

        $this->flushSession();
        $this->post($this->page('public.trip.verify'), ['code' => $code])->assertSessionHasErrors('form');
    }

    public function test_the_code_is_only_for_the_traveller(): void
    {
        config(['travelsetu.sandbox_tools' => false]);
        $answer = $this->post($this->page('public.trip.code'))->getSession()->get('data');
        $this->assertNull($answer['code']);

        $message = $this->trip->lead->conversations()->first()->messages()->latest('id')->first();
        $this->assertSame('One-time code for the trip page.', $message->body);
        $this->assertSame('sent', $message->status);
        $this->assertArrayNotHasKey('secret', $message->meta, 'The code is gone once it is sent.');
    }

    public function test_a_code_cannot_be_guessed(): void
    {
        $code = $this->code();
        $wrong = $code === '111111' ? '222222' : '111111';
        for ($i = 0; $i < 5; $i++) {
            $this->post($this->page('public.trip.verify'), ['code' => $wrong])->assertSessionHasErrors(['form' => 'That code is not right. Please check and try again.']);
        }
        $this->post($this->page('public.trip.verify'), ['code' => $code])->assertSessionHasErrors(['form' => 'Too many wrong codes. Ask for a new one.']);
    }

    public function test_a_code_is_old_after_ten_minutes(): void
    {
        $code = $this->code();
        $this->travel(11)->minutes();
        $this->post($this->page('public.trip.verify'), ['code' => $code])->assertSessionHasErrors(['form' => 'This code has expired. Ask for a new one.']);
    }

    public function test_nobody_can_flood_a_traveller_with_codes(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->code();
        }
        $this->post($this->page('public.trip.code'))->assertSessionHasErrors('form');
    }

    public function test_one_trips_code_does_not_open_another_trip(): void
    {
        $this->open();
        $other = $this->bookedTrip(['title' => 'Bali']);
        $this->get(route('public.trip', $other->portal_token))->assertInertia(fn ($page) => $page->where('trip', null));
        $this->post(route('public.trip.sign', $other->portal_token), ['name' => 'Someone Else', 'agree' => true])->assertSessionHasErrors('form');
    }

    public function test_the_traveller_sends_a_paper_and_the_team_checks_it(): void
    {
        $traveller = $this->trip->travellers()->sole();
        $upload = ['traveller' => $traveller->id, 'type' => 'voter_id', 'number' => 'ABC1234567', 'file' => UploadedFile::fake()->image('card.jpg')];
        $this->post($this->page('public.trip.upload'), $upload)->assertSessionHasErrors('form');

        $this->open();
        $this->post($this->page('public.trip.upload'), $upload)->assertSessionHasNoErrors();
        $paper = $traveller->documents()->sole();
        $this->assertSame(['received', 'ABC1234567', true], [$paper->status, $paper->number, $paper->from_traveller]);
        Storage::disk(config('travelsetu.private_disk'))->assertExists($paper->path);
        $this->assertStringNotContainsString('card', $paper->path);

        $this->actingAs($this->personWith('documents', 3))->post(route('documents.papers.review', [$this->trip, $paper]), ['accept' => false])->assertSessionHasErrors('note');
        $this->post(route('documents.papers.review', [$this->trip, $paper]), ['accept' => true])->assertSessionHasNoErrors();
        $this->assertSame('verified', $paper->fresh()->status);
    }

    public function test_only_photos_and_pdfs_are_taken(): void
    {
        $this->open();
        $traveller = $this->trip->travellers()->sole();
        foreach (['page.html' => 'text/html', 'tool.exe' => 'application/x-msdownload', 'picture.svg' => 'image/svg+xml'] as $name => $type) {
            $this->post($this->page('public.trip.upload'), ['traveller' => $traveller->id, 'type' => 'photo', 'file' => UploadedFile::fake()->create($name, 10, $type)])->assertSessionHasErrors('file');
        }
        $someoneElse = $this->bookedTrip()->travellers()->sole();
        $this->post($this->page('public.trip.upload'), ['traveller' => $someoneElse->id, 'type' => 'photo', 'file' => UploadedFile::fake()->image('a.jpg')])->assertSessionHasErrors('traveller');
    }

    public function test_the_page_never_shows_costs_or_internal_files(): void
    {
        $item = $this->trip->items()->first();
        app(TripDesk::class)->saveItem($this->trip, ['cost' => 77777, 'sell' => 88888, 'vendor' => 'Secret Supplier', 'note' => 'Do not tell'], $item);
        foreach (['ticket' => 'ticket.pdf', 'supplier' => 'net-rates.pdf'] as $category => $name) {
            app(TripDesk::class)->addFile($this->trip, UploadedFile::fake()->create($name, 10, 'application/pdf'), $category);
        }
        $this->trip->update(['pack_sent_at' => now()]);
        $this->open();

        $page = html_entity_decode($this->get($this->page())->assertOk()->getContent());
        $this->assertStringContainsString('ticket.pdf', $page);
        foreach (['77777', '88888', 'Secret Supplier', 'Do not tell', 'net-rates.pdf'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $page);
        }
    }

    public function test_a_file_opens_only_with_its_signed_link_and_only_if_it_is_for_the_traveller(): void
    {
        $desk = app(TripDesk::class);
        $pack = app(TravelPack::class);
        $ticket = $desk->addFile($this->trip, UploadedFile::fake()->create('ticket.pdf', 10, 'application/pdf'), 'ticket');
        $internal = $desk->addFile($this->trip, UploadedFile::fake()->create('rates.pdf', 10, 'application/pdf'), 'supplier');

        $this->get($pack->fileLink($ticket))->assertOk();
        $this->get($pack->fileLink($internal))->assertNotFound();
        $this->get(route('public.file', [agency()->id, $ticket->id]))->assertForbidden();
        $this->travel(61)->days();
        $this->get($pack->fileLink(TripFile::query()->findOrFail($ticket->id)))->assertOk();
    }

    public function test_the_traveller_signs_the_plan_and_asks_for_changes(): void
    {
        $this->open();
        $this->post($this->page('public.trip.sign'), ['name' => 'Priya Nair', 'agree' => true])->assertSessionHasNoErrors();
        $this->post($this->page('public.trip.sign'), ['name' => 'Someone Else', 'agree' => true]);
        $this->assertSame('Priya Nair', $this->trip->fresh()->itinerary_signed_name, 'The first signature stays.');

        $this->post($this->page('public.trip.change'), ['text' => 'A room on the ground floor, please.'])->assertSessionHasNoErrors();
        $this->assertTrue($this->trip->lead->fresh()->needs_human);
    }

    public function test_the_money_on_the_page_follows_the_ledger(): void
    {
        app(Cashier::class)->record($this->trip->invoices()->where('kind', 'advance')->sole(), 25200, 'upi');
        $this->trip->ledgerEntries()->create(['tag' => 'discount', 'direction' => 'credit', 'amount' => 4000, 'note' => 'Goodwill', 'entered_on' => '2027-02-10']);
        $this->open();
        $this->get($this->page())->assertInertia(fn ($page) => $page->where('trip.money', ['total' => '₹80,000', 'paid' => '₹25,200', 'left' => '₹54,800', 'tcs' => null]));
    }

    public function test_the_team_gets_a_preview_but_cannot_sign(): void
    {
        $this->actingAs($this->owner())->get($this->page())->assertInertia(fn ($page) => $page->where('preview', true)->whereNot('trip', null));
        $this->post($this->page('public.trip.sign'), ['name' => 'Asha Rao', 'agree' => true])->assertSessionHasErrors('form');

        $stranger = $this->inside($this->otherAgency(), fn () => $this->owner());
        $this->actingAs($stranger)->get($this->page())->assertInertia(fn ($page) => $page->where('trip', null));
        $this->assertSame(0, ItineraryVersion::query()->count());
    }

    private function otherAgency()
    {
        $mine = agency();
        $other = $this->agency();
        $this->enter($mine);

        return $other;
    }
}
