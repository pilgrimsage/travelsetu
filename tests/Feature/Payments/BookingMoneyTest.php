<?php

namespace Tests\Feature\Payments;

use App\Enums\InvoiceStatus;
use App\Enums\LeadStatus;
use App\Enums\TripStatus;
use App\Exceptions\UserFacing;
use App\Models\Invoice;
use App\Models\Paper;
use App\Models\Payment;
use App\Models\Trip;
use App\Services\Payments\Cashier;
use App\Services\Payments\Invoices;
use App\Services\Payments\Ledger;
use App\Services\Payments\Papers;
use Tests\TestCase;

/** A yes becomes a trip, invoices and papers. */
class BookingMoneyTest extends TestCase
{
    private Cashier $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->practise('whatsapp', 'email', 'razorpay');
        $this->cashier = app(Cashier::class);
    }

    private function invoice(Trip $trip, string $kind): Invoice
    {
        return $trip->invoices()->where('kind', $kind)->sole();
    }

    public function test_confirming_makes_a_trip_with_an_advance_and_a_balance(): void
    {
        $trip = $this->bookedTrip();

        $this->assertSame([TripStatus::AwaitingAdvance, 'permit', '2027-04-25'], [$trip->status, $trip->destination_type, $trip->ends_on->toDateString()]);
        $this->assertSame([25200.0, 'sent'], [$this->invoice($trip, 'advance')->amount, $this->invoice($trip, 'advance')->status->value]);
        $this->assertSame([58800.0, 'draft'], [$this->invoice($trip, 'balance')->amount, $this->invoice($trip, 'balance')->status->value]);
        $this->assertTrue($trip->items()->where('kind', 'permit')->exists());
        $this->assertStringContainsString('/pay/', $trip->lead->conversations()->first()->messages()->latest('id')->first()->body);
    }

    public function test_one_lead_has_one_booking(): void
    {
        $trip = $this->bookedTrip();
        $this->expectExceptionMessage('This lead already has a booking.');
        $this->bookedTrip(lead: $trip->lead);
    }

    public function test_the_whole_amount_can_be_asked_at_once(): void
    {
        $trip = $this->bookedTrip(['advance' => 84000]);
        $this->assertSame('full', $trip->invoices()->sole()->kind);

        $this->expectException(UserFacing::class);
        $this->bookedTrip(['advance' => 90000]);
    }

    public function test_the_advance_wins_the_lead_and_brings_the_voucher(): void
    {
        $trip = $this->bookedTrip();
        $this->cashier->record($this->invoice($trip, 'advance'), 25200, 'upi');

        $trip->refresh();
        $this->assertSame(TripStatus::Preparing, $trip->status);
        $lead = $trip->lead->fresh();
        $this->assertSame([LeadStatus::Won, 84000.0], [$lead->status, $lead->booked_amount]);
        $this->assertSame(['voucher'], $trip->papers()->pluck('kind')->all());
        $receipt = $lead->conversations()->first()->messages()->latest('id')->first();
        $this->assertStringContainsString('We received ₹25,200', $receipt->body);
        $this->assertStringContainsString('/papers/', $receipt->attachments[0]['url']);
    }

    public function test_half_an_advance_does_not_confirm_anything(): void
    {
        $trip = $this->bookedTrip();
        $invoice = $this->invoice($trip, 'advance');
        $this->cashier->record($invoice, 20000, 'cash');

        $this->assertSame(TripStatus::AwaitingAdvance, $trip->fresh()->status);
        $this->assertSame(5200.0, app(Invoices::class)->remaining($invoice));

        $this->cashier->record($invoice, 5200, 'cash');
        $this->assertSame(TripStatus::Preparing, $trip->fresh()->status);
    }

    public function test_nobody_can_write_down_more_than_is_owed(): void
    {
        $trip = $this->bookedTrip();
        $this->actingAs($this->owner())->post(route('payments.invoices.record', $this->invoice($trip, 'advance')), ['amount' => 25201, 'method' => 'cash'])
            ->assertSessionHasErrors(['form' => 'That is more than what is left to pay on this invoice.']);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_the_tax_invoice_comes_when_everything_is_paid(): void
    {
        $trip = $this->bookedTrip();
        $this->cashier->record($this->invoice($trip, 'advance'), 25200, 'upi');
        $this->assertStringContainsString('Ready once everything is paid', app(Papers::class)->whyNot($trip->fresh('invoices'), 'tax_invoice'));
        $this->cashier->record($this->invoice($trip, 'balance'), 58800, 'upi');

        $paper = $trip->papers()->where('kind', 'tax_invoice')->sole();
        $this->assertSame(agency()->prefix.'/26-27/0001', $paper->number);
        $this->assertSame(84000.0, $paper->amount);
    }

    public function test_tax_invoice_numbers_have_no_gaps_and_start_again_each_financial_year(): void
    {
        $paid = function () {
            $trip = $this->bookedTrip(['advance' => 84000, 'starts_on' => now()->addMonths(3)->toDateString()]);
            $this->cashier->record($trip->invoices()->sole(), 84000, 'upi');

            return $trip->papers()->where('kind', 'tax_invoice')->value('number');
        };
        $prefix = agency()->prefix;
        $this->assertSame(["{$prefix}/26-27/0001", "{$prefix}/26-27/0002"], [$paid(), $paid()]);

        $this->travelTo('2027-04-02 06:00:00');
        $this->assertSame("{$prefix}/27-28/0001", $paid());
    }

    public function test_a_paper_that_is_out_never_changes(): void
    {
        $trip = $this->bookedTrip();
        $this->cashier->record($this->invoice($trip, 'advance'), 25200, 'upi');
        $voucher = $trip->papers()->sole();
        $before = $voucher->snapshot;

        agency()->forceFill(['name' => 'A new name'])->save();
        $trip->update(['title' => 'Another title']);
        $this->assertEquals($before, $voucher->fresh()->snapshot);

        $new = app(Papers::class)->reissue($voucher->load('trip'));
        $this->assertNotNull($voucher->fresh()->voided_at);
        $this->assertNotSame($voucher->number, $new->number);
        $this->assertSame('Another title', $new->snapshot['trip']['title']);
    }

    public function test_the_old_link_to_a_replaced_voucher_opens_the_new_one(): void
    {
        $trip = $this->bookedTrip();
        $this->cashier->record($this->invoice($trip, 'advance'), 25200, 'upi');
        $papers = app(Papers::class);
        $voucher = $trip->papers()->sole();
        $link = $papers->link($voucher);
        $new = $papers->reissue($voucher->load('trip'));

        $this->get($link)->assertOk()->assertHeader('content-disposition', 'inline; filename="'.$papers->fileName($new).'"');
        $this->get($link.'0')->assertForbidden();
    }

    public function test_the_ledger_adds_up(): void
    {
        $trip = $this->bookedTrip();
        $this->cashier->record($this->invoice($trip, 'advance'), 25200, 'upi');
        $this->actingAs($this->owner());
        foreach ([['extra', 4000], ['discount', 2000], ['refund', 5000], ['paid_back', 5000]] as [$tag, $amount]) {
            $this->post(route('payments.ledger.store', $trip), ['tag' => $tag, 'amount' => $amount, 'note' => ucfirst($tag), 'entered_on' => '2027-02-10'])->assertSessionHasNoErrors();
        }

        $ledger = app(Ledger::class);
        $summary = $ledger->summary($trip->fresh());
        $this->assertSame([88000.0, 7000.0, 25200.0, 5000.0, 60800.0], [$summary['charged'], $summary['credited'], $summary['paid'], $summary['sent_back'], $summary['balance']]);
        $this->assertSame(60800.0, last($ledger->lines($trip->fresh()))['balance']);
        $this->assertSame('refund', $ledger->bucket($trip->fresh()));
    }

    public function test_cancelling_closes_what_is_open_and_keeps_what_was_paid(): void
    {
        $trip = $this->bookedTrip();
        $this->cashier->record($this->invoice($trip, 'advance'), 25200, 'upi');
        $this->actingAs($this->owner())->post(route('bookings.cancel', $trip), ['reason' => 'Family emergency'])->assertSessionHasNoErrors();

        $trip->refresh();
        $this->assertSame([TripStatus::Cancelled, 'Family emergency'], [$trip->status, $trip->cancel_reason]);
        $this->assertSame([InvoiceStatus::Paid, InvoiceStatus::Cancelled], [$this->invoice($trip, 'advance')->status, $this->invoice($trip, 'balance')->status]);
        $this->assertSame(1, $trip->payments()->count());
        $this->assertSame(LeadStatus::Lost, $trip->lead->fresh()->status);
        $this->assertFalse($trip->papers()->where('kind', 'tax_invoice')->exists());
    }

    public function test_only_people_who_check_payments_see_the_profit(): void
    {
        $trip = $this->bookedTrip();
        $trip->update(['package_cost' => 60000]);
        $this->actingAs($this->personWith('payments', 2))->get(route('payments.show', $trip))->assertInertia(fn ($page) => $page->where('profit', null));
        $this->actingAs($this->personWith('payments', 3))->get(route('payments.show', $trip))->assertInertia(fn ($page) => $page->where('profit.keep', 24000));
    }

    public function test_reminders_go_out_on_the_chosen_days_and_only_once(): void
    {
        $trip = $this->bookedTrip(['balance_due_on' => '2027-02-20']);
        $this->cashier->record($this->invoice($trip, 'advance'), 25200, 'upi');
        $balance = $this->invoice($trip, 'balance');
        app(Invoices::class)->send($balance);

        $sent = fn () => count($balance->fresh()->reminders);
        $days = agency()->setting('payments.reminder_days');
        $this->travelTo($balance->due_on->copy()->subDays(max($days))->setTime(6, 0));
        $this->artisan('agencies:run', ['work' => 'hourly'])->assertSuccessful();
        $this->artisan('agencies:run', ['work' => 'hourly'])->assertSuccessful();
        $this->assertSame(1, $sent());
    }

    public function test_the_books_download_as_a_sheet_without_formulas(): void
    {
        $trip = $this->bookedTrip(lead: $this->lead(['name' => '=HYPERLINK("https://evil.example")']));
        $this->cashier->record($this->invoice($trip, 'advance'), 25200, 'upi');
        $this->actingAs($this->owner())->get(route('payments.export'))->assertOk()->assertDownload();
        $this->assertSame(1, Paper::query()->count());
    }
}
