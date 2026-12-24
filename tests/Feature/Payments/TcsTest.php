<?php

namespace Tests\Feature\Payments;

use App\Models\Invoice;
use App\Models\Message;
use App\Models\Paper;
use App\Models\Payment;
use App\Models\Trip;
use App\Services\Itineraries\ItineraryDocument;
use App\Services\Notifications\NotificationCenter;
use App\Services\Payments\Bookings;
use App\Services\Payments\Cashier;
use App\Services\Payments\Invoices;
use App\Services\Payments\Ledger;
use App\Services\Payments\Papers;
use App\Services\Payments\ProfitSheet;
use App\Services\Payments\Tcs;
use App\Services\Payments\TcsDesk;
use App\Support\DateRange;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Tax collected at source on trips abroad. Nothing of it may show while it is switched off. */
class TcsTest extends TestCase
{
    private const PAN = 'ABCPN1234F';

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency('scale');
        $this->practise('whatsapp', 'email', 'razorpay');
    }

    private function switchOn(array $more = []): void
    {
        agency()->putSettings(['tcs' => ['enabled' => true] + $more]);
    }

    /** @return array{0: Invoice, 1: Invoice} the advance and the balance */
    private function invoices(Trip $trip): array
    {
        return [$trip->invoices()->where('kind', 'advance')->sole(), $trip->invoices()->where('kind', 'balance')->sole()];
    }

    private function sums(Invoice ...$invoices): array
    {
        return array_map(fn (Invoice $i) => [$i->price(), $i->tcs, $i->amount], array_map(fn (Invoice $i) => $i->fresh(), $invoices));
    }

    private function pay(Invoice $invoice, ?float $amount = null): Payment
    {
        return app(Cashier::class)->record($invoice->fresh(), $amount ?? $invoice->fresh()->amount, 'upi');
    }

    public function test_nothing_changes_while_it_is_off(): void
    {
        $trip = $this->bookedTrip();
        $this->assertSame([[25200.0, 0.0, 25200.0], [58800.0, 0.0, 58800.0]], $this->sums(...$this->invoices($trip)));
        $this->assertFalse($trip->collects_tcs);
        $this->pay($this->invoices($trip)[0]);
        $page = $this->actingAs($this->owner())->get(route('payments.show', $trip))->assertOk();
        $page->assertInertia(fn ($page) => $page->where('tcs.is_on', false)->where('tcs.collects', false)->where('summary.tcs', 0)->where('summary.charged', 84000));
        $this->assertNull(Paper::query()->sole()->snapshot['tcs']);
        $this->assertStringNotContainsString('TCS', Message::query()->pluck('body')->implode(' '));
        $this->assertNull(app(Tcs::class)->warning('Bhutan'));
        $this->assertNull(app(Bookings::class)->proposal($this->lead())['tcs']);
    }

    public function test_a_trip_abroad_has_it_on_top_of_every_invoice(): void
    {
        $this->switchOn();
        $lead = $this->lead();
        $lead->customer->update(['pan' => self::PAN]);
        $trip = $this->bookedTrip(lead: $lead);
        [$advance, $balance] = $this->invoices($trip);
        $this->assertSame([[25200.0, 504.0, 25704.0], [58800.0, 1176.0, 59976.0]], $this->sums($advance, $balance));
        $this->assertStringContainsString('₹25,704 (with ₹504 TCS)', Message::query()->latest('id')->first()->body);

        // The price of the trip, what the agency earns and the reports stay the same.
        $this->assertSame([84000.0, 84000.0], [$trip->total, app(ProfitSheet::class)->for($trip)['sell']]);
        $summary = app(Ledger::class)->summary($trip->fresh());
        $this->assertSame([85680.0, 1680.0, 85680.0], [$summary['charged'], $summary['tcs'], $summary['balance']]);

        $this->assertSame([504.0], [$this->pay($advance)->tcs]);
        $this->assertSame(84000.0, $lead->fresh()->booked_amount);
        $lines = app(Ledger::class)->lines($trip->fresh());
        $this->assertSame(['Trip price, Bhutan, five nights', 'TCS 2% on the advance', 'TCS 2% on the balance', 'Advance received, UPI'], array_column($lines, 'text'));
        $this->assertSame(59976.0, end($lines)['balance']);

        $this->pay($balance);
        $this->assertSame(0.0, app(Ledger::class)->summary($trip->fresh())['balance']);
        // GST is on the price only.
        $paper = Paper::query()->where('kind', 'tax_invoice')->sole();
        $this->assertEquals([85680, 84000, 80000, 4000], [$paper->amount, $paper->snapshot['tax']['total'], $paper->snapshot['tax']['taxable'], $paper->snapshot['tax']['tax']]);
        $this->assertSame([1680, '2%', self::PAN], [$paper->snapshot['tcs']['amount'], $paper->snapshot['tcs']['rate'], $paper->pan()]);
        $this->assertStringNotContainsString(self::PAN, json_encode($paper->snapshot), 'It is stored encrypted.');
        $this->assertNull(Paper::query()->where('kind', 'voucher')->sole()->pan(), 'Hotels see the voucher.');
        $html = view('pdf.paper', ['paper' => $paper, 'title' => 'Tax invoice', 'data' => $paper->snapshot, 'logo' => null, 'money' => fn ($a) => agency()->money($a)])->render();
        foreach (['Price with GST', 'TCS 2%', '₹1,680', '₹85,680', 'PAN '.self::PAN, 'section 394'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertNotEmpty(app(Papers::class)->pdf($paper));
        // What a customer is worth to the agency has no tax in it.
        $this->actingAs($this->owner())->get(route('customers.show', $lead->customer_id))->assertInertia(fn ($page) => $page->where('customer.spent', 84000)->where('customer.pan', self::PAN));
    }

    public function test_a_trip_inside_india_has_none(): void
    {
        $this->switchOn();
        $trip = $this->bookedTrip(['title' => 'Kerala'], $this->lead(['destination' => 'Kerala']));
        $this->assertSame([[25200.0, 0.0, 25200.0], [58800.0, 0.0, 58800.0]], $this->sums(...$this->invoices($trip)));
        $this->assertNull(app(Tcs::class)->warning('Munnar, Kerala'));
    }

    public function test_without_a_pan_it_is_more_until_the_traveller_types_it(): void
    {
        $this->switchOn();
        $trip = $this->bookedTrip();
        [$advance, $balance] = $this->invoices($trip);
        $this->assertSame([[25200.0, 1260.0, 26460.0], [58800.0, 2940.0, 61740.0]], $this->sums($advance, $balance));

        $page = fn () => $this->get(route('public.pay', $advance->token))->assertOk();
        $page()->assertInertia(fn ($page) => $page->where('tcs', ['price' => 25200, 'amount' => 1260, 'rate' => '5%', 'with_pan' => '2%'])->where('invoice.remaining', 26460));
        // A payment page with the old amount is open somewhere.
        $link = app(Invoices::class)->gatewayLink($advance->fresh());

        $this->post(route('public.pay.pan', $advance->token), ['pan' => '12345'])->assertSessionHasErrors(['pan' => 'A PAN has 10 characters, like AAAAA0000A.']);
        $this->post(route('public.pay.pan', $advance->token), ['pan' => 'abcpn 1234f'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(self::PAN, $trip->customer->fresh()->pan);
        $this->assertNotSame(self::PAN, DB::table('customers')->where('id', $trip->customer_id)->value('pan'), 'It is stored encrypted.');
        $this->assertSame([[25200.0, 504.0, 25704.0], [58800.0, 1176.0, 59976.0]], $this->sums($advance, $balance));
        $this->assertSame('cancelled', $link->fresh()->status);
        $page()->assertInertia(fn ($page) => $page->where('tcs.with_pan', null)->where('invoice.remaining', 25704));

        // Somebody with the link can't put in another one.
        $this->post(route('public.pay.pan', $advance->token), ['pan' => 'ZZZPZ9999Z'])->assertSessionHasErrors('form');
        $this->assertSame(self::PAN, $trip->customer->fresh()->pan);
    }

    public function test_an_invoice_with_money_on_it_keeps_its_rate(): void
    {
        $this->switchOn();
        $trip = $this->bookedTrip();
        [$advance, $balance] = $this->invoices($trip);
        $this->assertSame(476.19, $this->pay($advance, 10000)->tcs);
        $this->get(route('public.pay', $advance->token))->assertInertia(fn ($page) => $page->where('tcs.with_pan', null));

        $this->actingAs($this->owner())->patch(route('payments.pan', $trip), ['pan' => self::PAN])->assertRedirect()->assertSessionHas('success', 'The PAN is saved. One open invoice has a new amount. Send it again if it is already out.');
        $this->assertSame([[25200.0, 1260.0, 26460.0], [58800.0, 1176.0, 59976.0]], $this->sums($advance, $balance));

        // The parts add up to the paisa, however it is paid.
        $this->pay($advance, 3333.33);
        $this->pay($advance, 13126.67);
        $this->assertSame([1260.0, 26460.0], [(float) $advance->payments()->sum('tcs'), (float) $advance->payments()->sum('amount')]);
        $this->assertTrue($advance->fresh()->isPaid());
        $this->pay($balance);
        $paper = Paper::query()->where('kind', 'tax_invoice')->sole();
        $this->assertSame(['5% and 2%', 2436], [$paper->snapshot['tcs']['rate'], $paper->snapshot['tcs']['amount']]);
    }

    public function test_a_person_can_leave_it_off_with_a_reason_and_put_it_back(): void
    {
        $this->switchOn();
        $trip = $this->bookedTrip();
        $this->actingAs($this->owner());
        $this->patch(route('payments.tcs', $trip), ['collect' => false])->assertSessionHasErrors(['note' => 'Write why, so your accountant can follow it.']);
        $this->patch(route('payments.tcs', $trip), ['collect' => false, 'note' => 'Lives in Dubai'])->assertRedirect()->assertSessionHas('success', 'TCS is off for this trip. 2 open invoices have new amounts. Send them again if they are already out.');
        $this->assertSame([[25200.0, 0.0, 25200.0], [58800.0, 0.0, 58800.0]], $this->sums(...$this->invoices($trip)));
        $this->assertSame([false, 'Lives in Dubai'], [$trip->fresh()->collects_tcs, $trip->fresh()->tcs_note]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'tcs.off', 'description' => "TCS was left off {$trip->ref}: Lives in Dubai"]);

        $this->patch(route('payments.tcs', $trip), ['collect' => true])->assertRedirect();
        $this->assertSame([[25200.0, 1260.0, 26460.0], [58800.0, 2940.0, 61740.0]], $this->sums(...$this->invoices($trip)));
        $this->assertNull($trip->fresh()->tcs_note);

        // Viewers look, they do not change taxes.
        $this->actingAs($this->personWith('payments', 1))->patch(route('payments.tcs', $trip), ['collect' => true])->assertForbidden();
        // Off in Settings: what is on stays, nothing new is added.
        agency()->putSettings(['tcs' => ['enabled' => false]]);
        $this->actingAs($this->owner());
        $this->assertSame([1260.0, 2940.0], array_map(fn (Invoice $i) => $i->tcs, $this->invoices($trip)));
        $this->patch(route('payments.tcs', $trip), ['collect' => true])->assertSessionHasErrors(['form' => 'Switch TCS on in Settings first.']);
    }

    public function test_the_choice_is_made_when_the_booking_is_confirmed(): void
    {
        $this->switchOn();
        $form = fn (array $more) => $more + ['title' => 'Bhutan', 'starts_on' => '2027-04-20', 'nights' => 5, 'adults' => 2, 'total' => 84000, 'advance' => 25200];
        $this->actingAs($this->owner());
        $lead = $this->lead();
        $this->assertSame(['abroad' => true, 'has_pan' => false, 'counted' => 1.0, 'percent' => 2.0, 'percent_without_pan' => 5.0], app(Bookings::class)->proposal($lead)['tcs']);
        $this->post(route('leads.confirm', $lead), $form(['collect_tcs' => true, 'pan' => 'ABC']))->assertSessionHasErrors('pan');
        $this->post(route('leads.confirm', $lead), $form(['collect_tcs' => true, 'pan' => 'abcpn1234f']))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([504.0, 2.0], [$lead->trips()->sole()->invoices()->first()->tcs, $lead->trips()->sole()->invoices()->first()->tcs_percent]);

        $lead = $this->lead();
        $this->post(route('leads.confirm', $lead), $form(['collect_tcs' => false, 'tcs_note' => 'Only the hotel']))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([0.0, 'Only the hotel'], [$lead->trips()->sole()->invoices()->first()->tcs, $lead->trips()->sole()->tcs_note]);

        // A place the lists do not know. A person says it is in India.
        $lead = $this->lead(['destination' => 'Rann of Kutch']);
        $this->post(route('leads.confirm', $lead), $form(['collect_tcs' => false]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(0.0, $lead->trips()->sole()->invoices()->first()->tcs);
    }

    public function test_it_can_be_worked_out_on_the_price_before_gst(): void
    {
        $this->switchOn(['on_price_with_gst' => false]);
        [$advance] = $this->invoices($this->bookedTrip());
        $this->assertSame([[25200.0, 1200.0, 26400.0]], $this->sums($advance));
        agency()->putSettings(['tax' => ['enabled' => false]]);
        [$advance] = $this->invoices($this->bookedTrip());
        $this->assertSame([[25200.0, 1260.0, 26460.0]], $this->sums($advance), 'There is no GST to take out.');
    }

    public function test_a_company_gave_its_pan_with_its_gstin(): void
    {
        $this->switchOn();
        $lead = $this->lead();
        $trip = $this->bookedTrip(lead: $lead);
        $this->actingAs($this->owner())->patch(route('customers.update', $lead->customer), ['name' => 'Priya Nair', 'phone' => $lead->phone, 'gstin' => '19ABCPN1234F1Z5'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([[25200.0, 504.0, 25704.0], [58800.0, 1176.0, 59976.0]], $this->sums(...$this->invoices($trip)));
    }

    public function test_a_new_price_or_a_new_invoice_gets_its_tcs(): void
    {
        $this->switchOn();
        $trip = $this->bookedTrip();
        [$advance, $balance] = $this->invoices($trip);
        $this->actingAs($this->owner());
        $this->patch(route('payments.invoices.update', $balance), ['price' => 50000, 'title' => 'Balance'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([[50000.0, 2500.0, 52500.0]], $this->sums($balance));
        $this->get(route('payments.show', $trip))->assertInertia(fn ($page) => $page->where('summary.uninvoiced', 8800));
        $this->post(route('payments.invoices.store', $trip), ['kind' => 'extra', 'price' => 8800, 'due_on' => '2027-03-01'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([[8800.0, 440.0, 9240.0]], $this->sums($trip->invoices()->where('kind', 'extra')->sole()));
        $this->get(route('payments.show', $trip))->assertInertia(fn ($page) => $page->where('summary.uninvoiced', 0)->where('tcs.amount', 4200));

        // A cancelled invoice takes its TCS with it.
        $this->post(route('payments.invoices.cancel', $trip->invoices()->where('kind', 'extra')->sole()))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([3760.0, 87760.0], [app(Ledger::class)->summary($trip->fresh())['tcs'], app(Ledger::class)->summary($trip->fresh())['charged']]);
        $this->assertNotNull($advance);
    }

    public function test_the_list_for_the_accountant_and_the_reminder_to_pay_it(): void
    {
        $this->switchOn();
        $lead = $this->lead();
        $lead->customer->update(['pan' => self::PAN]);
        $trip = $this->bookedTrip(lead: $lead);
        // Midnight in India is still the day before in UTC, and it must count for the new month.
        $this->travelTo('2027-02-28 18:20:00');
        $this->pay($this->invoices($trip)[0], 10000);
        $this->travelTo('2027-02-28 18:40:00');
        $this->pay($this->invoices($trip)[0]->fresh(), 15704);
        $this->bookedTrip(['title' => 'Goa'], $this->lead(['destination' => 'Goa']));

        $rows = app(TcsDesk::class)->register(DateRange::of('custom', '2027-02-01', '2027-02-28'));
        $this->assertSame([['day' => '2027-02-28', 'customer' => 'Priya Nair', 'pan' => self::PAN, 'trip' => 'Bhutan, five nights', 'destination' => 'Bhutan',
            'invoice' => $this->invoices($trip)[0]->number, 'amount' => 10000.0, 'percent' => 2.0, 'tcs' => 196.08, 'pay_by' => '2027-03-07']], $rows->all());
        $this->assertSame(['2027-03-01', 307.92, '2027-04-07'], array_values(array_intersect_key(app(TcsDesk::class)->register(DateRange::of('all'))->last(), array_flip(['day', 'tcs', 'pay_by']))));

        $bell = fn ($user) => app(NotificationCenter::class)->for($user)->firstWhere('title', 'Pay the TCS of February by 7 Mar');
        $this->assertSame('₹196.08 was collected for the government. The list is under Money received.', $bell($this->owner())['text']);
        $this->assertNull($bell($this->personWith('payments', 2)));
        $this->actingAs($this->owner())->get($bell($this->owner())['url'])->assertInertia(fn ($page) => $page->where('tcsTotal', 196.08)->where('receivedTotal', 10000));
        $this->travelTo('2027-03-08 06:00:00');
        $this->assertNull($bell($this->owner()));

        $sheet = $this->get(route('payments.export', ['view' => 'tcs']))->assertOk();
        $this->assertStringContainsString('tcs-collected', (string) $sheet->headers->get('content-disposition'));
    }

    public function test_settings(): void
    {
        $save = fn (array $values) => $this->patch(route('settings.update'), ['section' => 'tcs', 'values' => $values + ['enabled' => true, 'percent' => 2, 'percent_without_pan' => 5, 'on_price_with_gst' => true]]);
        $this->actingAs($this->owner());
        $this->get(route('settings.show', 'other'))->assertOk();
        $this->assertFalse(app(Tcs::class)->isOn());
        $save(['percent_without_pan' => 1])->assertSessionHasErrors('values.percent_without_pan');
        $save(['percent' => 0])->assertSessionHasErrors('values.percent');
        $save([])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(app(Tcs::class)->isOn());
        $this->actingAs($this->personWith('settings', 1));
        $save(['enabled' => false])->assertForbidden();
    }

    public function test_quotes_and_the_ai_say_it_before_the_invoice_does(): void
    {
        $this->switchOn();
        $line = 'TCS of 2% (5% without a PAN). It is income tax that is added on the invoice for trips abroad.';
        $document = app(ItineraryDocument::class)->fromVersion($this->draftFor($this->lead()));
        $this->assertSame($line, end($document['excluded']));
        $this->assertSame($line, app(Tcs::class)->warning('Bhutan'));
    }
}
