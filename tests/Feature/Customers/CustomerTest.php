<?php

namespace Tests\Feature\Customers;

use App\Enums\DocumentType;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Trip;
use App\Services\Account\DataExport;
use App\Services\Leads\LeadDesk;
use App\Services\Marketing\Audiences;
use App\Services\Payments\Cashier;
use App\Services\Trips\TravellerPapers;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class CustomerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->practise('whatsapp', 'email');
    }

    private function finishedTrip(array $lead = []): Trip
    {
        $trip = $this->bookedTrip(['advance' => 84000], $this->lead($lead + ['email' => 'priya@example.com']));
        app(Cashier::class)->record($trip->invoices()->sole(), 84000, 'upi');
        $trip->update(['starts_on' => '2027-01-01', 'ends_on' => '2027-01-06', 'status' => 'completed']);

        return $trip->fresh(['customer', 'lead']);
    }

    public function test_the_same_person_is_one_customer(): void
    {
        $first = $this->lead(['phone' => '+91 55500 12345']);
        $second = $this->lead(['phone' => '055500-12345', 'destination' => 'Bali']);
        $this->assertSame($first->customer_id, $second->customer_id);
        $this->assertSame(1, Customer::query()->count());
    }

    public function test_a_person_can_be_forgotten_while_the_books_stay(): void
    {
        $trip = $this->finishedTrip();
        [$lead, $customer] = [$trip->lead, $trip->customer];
        app(TravellerPapers::class)->save($trip, $trip->travellers()->first(), DocumentType::VoterId, ['status' => 'received', 'number' => 'ABC1234567'], UploadedFile::fake()->image('id.jpg'));
        $file = $trip->travellers()->first()->documents()->value('path');
        $this->draftFor($lead);
        $lead->tasks()->create(['title' => 'Call back, Priya Nair']);
        app(LeadDesk::class)->transfer($lead, $this->member(), 'Priya Nair asked for someone else');
        $this->actingAs($this->owner())->post(route('leads.events.lock', $lead))->assertSessionHasNoErrors();
        $this->assertTrue($lead->events()->whereNotNull('locked_at')->exists());

        $this->delete(route('customers.destroy', $customer))->assertSessionHasNoErrors();

        $this->assertSoftDeleted($customer);
        $this->assertSame([0, 0], [$lead->events()->count(), $lead->conversations()->count()]);
        Storage::disk(config('travelsetu.private_disk'))->assertMissing($file);
        foreach (['customers', 'leads', 'lead_events', 'travellers', 'traveller_documents', 'conversations', 'messages', 'activity_logs', 'tasks', 'itinerary_versions', 'deliveries', 'team_messages', 'appointments', 'lead_transfers'] as $table) {
            $rows = json_encode(DB::table($table)->where('agency_id', agency()->id)->get());
            $this->assertStringNotContainsString('Priya', $rows, $table);
            $this->assertStringNotContainsString('priya@example.com', $rows, $table);
        }
        $this->assertSame(84000.0, (float) Payment::query()->sum('amount'));
    }

    public function test_someone_with_a_trip_ahead_cannot_be_forgotten_yet(): void
    {
        $trip = $this->bookedTrip();
        $this->actingAs($this->owner())->delete(route('customers.destroy', $trip->customer))->assertSessionHasErrors('form');
        $this->assertNotSoftDeleted($trip->customer);
    }

    public function test_ad_lists_hold_codes_instead_of_people(): void
    {
        $this->finishedTrip(['name' => 'Meera Joshi', 'phone' => '+91 55500 61616', 'email' => 'Me.Era@gmail.com'])->review()->create(['customer_id' => Customer::query()->value('id'), 'rating' => 5, 'submitted_at' => now()]);
        Customer::query()->update(['labels' => []]);
        $audiences = app(Audiences::class);

        $google = $audiences->rows('five_stars', forGoogle: true);
        $this->assertSame(['Email', 'Phone'], $google[0]);
        $this->assertSame([hash('sha256', 'meera@gmail.com'), hash('sha256', '+915550061616')], $google[1]);
        $this->assertSame([hash('sha256', 'me.era@gmail.com'), hash('sha256', '915550061616'), hash('sha256', 'meera'), hash('sha256', 'joshi')], $audiences->rows('five_stars', forGoogle: false)[1]);

        Customer::query()->update(['marketing_paused_at' => now()]);
        $this->assertCount(1, $audiences->rows('five_stars', forGoogle: false), 'People who said no are never part of a list.');
    }

    public function test_the_owner_takes_all_data_along_even_after_the_plan_ended(): void
    {
        $this->finishedTrip(['name' => '=1+1', 'requests' => 'Vegetarian']);
        agency()->forceFill(['status' => 'cancelled'])->save();
        $this->actingAs($this->owner())->get(route('billing.data'))->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])->get(route('billing.data'))->assertOk()->assertDownload();

        $zip = new ZipArchive;
        $zip->open($path = app(DataExport::class)->make());
        $names = array_map(fn (int $i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        $leads = $zip->getFromName('leads.csv');
        $zip->close();
        unlink($path);
        $this->assertSame(['leads.csv', 'customers.csv', 'trips.csv', 'travellers.csv', 'invoices.csv', 'payments.csv', 'messages.csv', 'reviews.csv'], $names);
        $this->assertStringContainsString("'=1+1", $leads);
        $this->assertSame(1, Lead::query()->count());
    }

    public function test_only_the_owner_downloads_everything(): void
    {
        $this->actingAs($this->member('manager'))->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])->get(route('billing.data'))->assertForbidden();
    }
}
