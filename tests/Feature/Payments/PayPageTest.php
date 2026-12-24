<?php

namespace Tests\Feature\Payments;

use App\Enums\TripStatus;
use App\Models\BankAccount;
use App\Models\Integration;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAgreement;
use App\Models\PaymentLink;
use App\Models\Task;
use App\Models\Trip;
use App\Services\Payments\Invoices;
use App\Services\Payments\Terms;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The page where a traveller reads the terms and pays, and the messages Razorpay sends us. */
class PayPageTest extends TestCase
{
    private Trip $trip;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->practise('whatsapp');
        $this->connectRazorpay();
        $this->trip = $this->bookedTrip();
        $this->invoice = $this->trip->invoices()->where('kind', 'advance')->sole();
    }

    private function connectRazorpay(): Integration
    {
        Http::fake(['api.razorpay.com/v1/payment_links' => Http::response(['id' => 'plink_1', 'short_url' => 'https://rzp.io/i/abc']), 'api.razorpay.com/v1/payment_links/*' => Http::response(['status' => 'cancelled'])]);
        $razorpay = Integration::for('razorpay');
        $razorpay->update(['status' => 'connected', 'checked_at' => now(), 'credentials' => ['key_id' => 'rzp_test', 'key_secret' => 'secret', 'webhook_secret' => 'hook-secret']]);

        return $razorpay;
    }

    private function press(array $data = []): TestResponse
    {
        return $this->post(route('public.pay.start', $this->invoice->token), $data + [
            'name' => 'Priya Nair', 'agree' => true, 'way' => 'gateway', 'seen' => ['amount' => 25200, 'terms' => 1], 'device' => ['timezone' => 'Asia/Kolkata'],
        ], ['X-Inertia' => 'true']);
    }

    private function paid(array $change = [], string $secret = 'hook-secret', string $event = 'evt_1'): TestResponse
    {
        $body = json_encode($change + ['event' => 'payment_link.paid', 'payload' => ['payment_link' => ['entity' => ['id' => 'plink_1']], 'payment' => ['entity' => ['id' => 'pay_1', 'amount' => 2520000, 'method' => 'upi']]]]);
        $url = route('webhooks.razorpay', Integration::for('razorpay')->webhook_key);

        return $this->call('POST', $url, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, $secret), 'HTTP_X_RAZORPAY_EVENT_ID' => $event], content: $body);
    }

    public function test_the_page_shows_what_is_left_and_the_terms(): void
    {
        $this->get(route('public.pay', $this->invoice->token))->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertInertia(fn ($page) => $page->component('public/Pay')->where('invoice.remaining', 25200)->where('way', 'gateway')->has('terms.lines'));
        $this->get(route('public.pay', 'not-a-token'))->assertNotFound();
    }

    public function test_nobody_pays_without_agreeing(): void
    {
        $this->press(['agree' => false])->assertSessionHasErrors('agree');
        $this->press(['name' => ''])->assertSessionHasErrors('name');

        $this->assertSame(0, PaymentAgreement::query()->count());
        Http::assertNothingSent();
    }

    public function test_the_agreement_is_kept_before_the_money_moves(): void
    {
        $this->press()->assertStatus(409)->assertHeader('X-Inertia-Location', 'https://rzp.io/i/abc');

        $agreement = PaymentAgreement::query()->sole();
        $this->assertSame(['Priya Nair', 25200.0], [$agreement->name, $agreement->amount]);
        $this->assertTrue(app(Terms::class)->isIntact($agreement));
        Http::assertSent(fn (Request $request) => $request['amount'] === 2520000 && $request['currency'] === 'INR' && $request->hasHeader('Authorization', 'Basic '.base64_encode('rzp_test:secret')));
    }

    public function test_a_changed_agreement_is_noticed(): void
    {
        $this->press();
        DB::table('payment_agreements')->update(['amount' => 1]);
        $this->assertFalse(app(Terms::class)->isIntact(PaymentAgreement::query()->sole()));
    }

    public function test_they_agree_to_what_was_on_their_screen(): void
    {
        $this->invoice->update(['amount' => 30000]);
        $this->press()->assertSessionHasErrors('form');

        $this->invoice->update(['amount' => 25200]);
        app(Terms::class)->publish(['New terms.']);
        $this->press()->assertSessionHasErrors('form');
        $this->assertSame(0, PaymentAgreement::query()->count());
    }

    public function test_a_gateway_that_is_down_keeps_no_agreement(): void
    {
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['error' => ['description' => 'Bad key']], 401)]);
        $this->press()->assertSessionHasErrors(['form' => 'Razorpay said: Bad key']);
        $this->assertSame([0, 0], [PaymentAgreement::query()->count(), PaymentLink::query()->count()]);
    }

    public function test_razorpay_tells_us_and_the_trip_moves_on(): void
    {
        $this->press();
        $this->paid()->assertOk();

        $payment = Payment::query()->sole();
        $this->assertSame([25200.0, 'upi', 'razorpay', 'pay_1'], [$payment->amount, $payment->method, $payment->gateway, $payment->gateway_payment_id]);
        $this->assertSame(PaymentAgreement::query()->value('id'), $payment->agreement_id);
        $this->assertSame(TripStatus::Preparing, $this->trip->fresh()->status);
        $this->assertTrue($this->invoice->fresh()->isPaid());
    }

    public function test_the_same_payment_twice_is_one_payment(): void
    {
        $this->press();
        $this->paid();
        $this->paid();
        // Razorpay may also send a new event about the same payment.
        $this->paid(event: 'evt_2')->assertOk();

        $this->assertSame(1, Payment::query()->count());
    }

    public function test_only_razorpay_can_say_that_something_was_paid(): void
    {
        $this->press();
        $this->paid(secret: 'guessed')->assertUnauthorized();
        $this->postJson(route('webhooks.razorpay', 'unknown-key'), [])->assertNotFound();

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_one_agencys_webhook_cannot_pay_another_agencys_invoice(): void
    {
        $this->press();
        $first = agency();
        $this->agency();
        $this->connectRazorpay()->update(['credentials' => ['key_id' => 'x', 'key_secret' => 'x', 'webhook_secret' => 'second-secret']]);
        $this->paid(secret: 'second-secret')->assertOk();

        $this->assertSame(0, $this->inside($first, fn () => Payment::query()->count()));
    }

    public function test_an_old_link_is_closed_when_the_amount_changes(): void
    {
        $this->press();
        $this->actingAs($this->owner())->patch(route('payments.invoices.update', $this->invoice), ['price' => 20000])->assertSessionHasNoErrors();

        $this->assertSame('cancelled', PaymentLink::query()->sole()->status);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/payment_links/plink_1/cancel'));
        $this->assertSame(20000.0, app(Invoices::class)->remaining($this->invoice->fresh()));
    }

    public function test_the_same_link_is_used_again(): void
    {
        $this->press();
        $this->press();
        $this->assertSame(1, PaymentLink::query()->count());
    }

    public function test_without_a_gateway_the_bank_details_are_shown(): void
    {
        Integration::for('razorpay')->update(['status' => 'disconnected']);
        BankAccount::query()->create(['label' => 'Main account', 'account_name' => agency()->name, 'bank_name' => 'State Bank', 'account_number' => '00001111222233', 'account_last4' => '2233', 'ifsc' => 'SBIN0000001', 'is_primary' => true]);
        $this->get(route('public.pay', $this->invoice->token))->assertInertia(fn ($page) => $page->where('way', 'transfer'));

        $this->press(['way' => 'transfer', 'reference' => 'UTR123'])->assertSessionHasNoErrors();
        $task = Task::query()->where('title', "Check the bank for {$this->invoice->number}")->sole();
        $this->assertStringContainsString('UTR123', $task->note);
        $this->assertSame('bank_transfer', PaymentAgreement::query()->sole()->method);
        $this->assertFalse($this->invoice->fresh()->isPaid(), 'Only a person who sees the money can say so.');
    }

    public function test_a_paid_or_cancelled_invoice_cannot_be_paid(): void
    {
        $this->press();
        $this->paid();
        $this->press()->assertSessionHasErrors(['form' => 'This invoice is already paid.']);
        $this->get(route('public.pay', $this->invoice->token))->assertInertia(fn ($page) => $page->where('invoice.status', 'paid')->has('receipts', 1)->whereNot('voucher', null));
    }

    public function test_the_practice_page_exists_only_for_practice_links(): void
    {
        $this->press();
        $this->get(route('public.pay.sandbox', [$this->invoice->token, 'plink_1']))->assertNotFound();
        $this->post(route('public.pay.sandbox.confirm', [$this->invoice->token, 'plink_1']), ['method' => 'upi', 'works' => true])->assertNotFound();
        $this->assertSame(0, Payment::query()->count());
    }
}
