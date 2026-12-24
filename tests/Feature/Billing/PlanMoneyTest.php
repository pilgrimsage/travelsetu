<?php

namespace Tests\Feature\Billing;

use App\Exceptions\UserFacing;
use App\Mail\NoticeMail;
use App\Models\ActivityLog;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Services\Billing\BillingDesk;
use App\Services\Platform\AgencyDesk;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** What an agency pays TravelSetu, and what happens when it doesn't. */
class PlanMoneyTest extends TestCase
{
    private BillingDesk $desk;

    protected function setUp(): void
    {
        parent::setUp();
        config(['travelsetu.billing.tax_percent' => 18]);
        $this->desk = app(BillingDesk::class);
    }

    /** An agency whose free days are over and that pays from today on. */
    private function paying(string $plan = 'growth', string $cycle = 'monthly'): SubscriptionInvoice
    {
        $this->agency($plan, 'trial');
        agency()->update(['trial_ends_at' => now()]);
        $this->desk->subscription()->update(['current_period_end' => now()]);

        return $this->pay($plan, $cycle);
    }

    private function plan(string $code): Plan
    {
        return Plan::query()->where('code', $code)->sole();
    }

    /** Choose a plan and pay for it on the same day. */
    private function pay(string $plan, string $cycle = 'monthly'): SubscriptionInvoice
    {
        $bill = $this->desk->checkout($this->plan($plan), $cycle, $this->owner());
        $this->desk->markPaid($bill, 'sandbox', 'pay_'.$bill->id);
        $this->enter(agency());

        return $bill->fresh();
    }

    private function nightly(string $day): void
    {
        $this->travelTo("{$day} 21:00:00");
        $this->desk->runDaily();
        $this->enter(agency());
    }

    private function period(SubscriptionInvoice $bill): array
    {
        return [$bill->period_start->toDateString(), $bill->period_end->toDateString()];
    }

    public function test_only_the_owner_buys_and_cancels(): void
    {
        $this->agency(status: 'trial');
        $manager = $this->member('manager');
        $this->actingAs($manager)->get(route('billing.show'))->assertOk();
        $this->post(route('billing.checkout'), ['plan' => 'growth', 'cycle' => 'monthly'])->assertForbidden();
        $this->post(route('billing.cancel'), ['cancel' => true])->assertForbidden();
        $this->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])->get(route('billing.data'))->assertForbidden();

        $this->actingAs($this->owner())->post(route('billing.checkout'), ['plan' => 'growth', 'cycle' => 'weekly'])->assertSessionHasErrors('cycle');
        $this->post(route('billing.checkout'), ['plan' => 'growth', 'cycle' => 'yearly'])->assertRedirect(route('billing.sandbox', SubscriptionInvoice::query()->sole()));
    }

    public function test_paying_early_keeps_the_free_days(): void
    {
        $this->agency('starter', 'trial');
        $bill = $this->pay('starter');
        $this->assertSame(['active', '2027-02-24', '2027-03-24'], [agency()->status, ...$this->period($bill)]);
        $this->assertSame([1999.0, 359.82, 2358.82], [$bill->amount, $bill->tax, $bill->total()]);
        $this->assertTrue(agency()->allows('ads.budget_shift'), 'The trial still has everything.');

        $this->travelTo('2027-02-25 06:00:00');
        $this->assertFalse(agency()->allows('ads.budget_shift'));
    }

    public function test_one_payment_counts_once(): void
    {
        $this->agency(status: 'trial');
        $bill = $this->pay('growth');
        $this->desk->markPaid($bill, 'razorpay', 'pay_again');
        $this->assertSame('sandbox', $bill->fresh()->gateway);
        $this->assertSame('2027-03-24', Subscription::query()->sole()->current_period_end->timezone('Asia/Kolkata')->toDateString());
    }

    public function test_the_next_bill_comes_early_and_goes_on_where_the_last_one_ends(): void
    {
        $first = $this->paying();
        $this->assertSame(['2027-02-10', '2027-03-10'], $this->period($first));

        $this->nightly('2027-03-01');
        $this->assertSame(1, SubscriptionInvoice::query()->count());
        $this->nightly('2027-03-06');
        $this->nightly('2027-03-07');
        $next = SubscriptionInvoice::query()->latest('id')->first();
        $this->assertSame([2, 'due', '2027-03-10', '2027-04-10'], [SubscriptionInvoice::query()->count(), $next->status, ...$this->period($next)]);

        $this->desk->markPaid($next, 'sandbox');
        $this->nightly('2027-03-20');
        $this->assertSame('active', agency()->status);
    }

    public function test_a_late_payer_has_a_week_and_is_then_paused(): void
    {
        $this->paying();
        $this->nightly('2027-03-06');
        $this->nightly('2027-03-10');
        $this->assertSame('past_due', agency()->status);
        $this->assertTrue(agency()->canWork());
        $this->nightly('2027-03-17');
        $this->assertSame(['suspended', 'billing'], [agency()->status, agency()->suspended_by]);

        $this->actingAs($this->owner())->get(route('leads.index'))->assertRedirect(route('billing.show'));
        $this->get(route('billing.show'))->assertOk()->assertInertia(fn ($page) => $page->where('desk.open_invoice.url', SubscriptionInvoice::query()->where('status', 'due')->sole()->checkout_url));
    }

    public function test_days_worked_while_the_bill_was_open_count_but_closed_days_do_not(): void
    {
        $this->paying();
        $this->nightly('2027-03-06');
        $this->nightly('2027-03-12');
        $this->desk->markPaid($late = SubscriptionInvoice::query()->where('status', 'due')->sole(), 'sandbox');
        $this->assertSame(['2027-03-10', '2027-04-10'], $this->period($late->fresh()));

        $this->enter(agency());
        $this->nightly('2027-04-06');
        $this->nightly('2027-04-10');
        $this->nightly('2027-04-20');
        $this->assertSame('suspended', agency()->status);
        $this->travelTo('2027-06-01 06:00:00');
        $this->desk->markPaid($bill = SubscriptionInvoice::query()->where('status', 'due')->sole(), 'sandbox');
        $this->enter(agency());
        $this->assertSame(['active', '2027-06-01', '2027-07-01'], [agency()->status, ...$this->period($bill->fresh())]);
    }

    public function test_unused_days_come_off_the_first_bill_of_another_plan(): void
    {
        $this->paying('starter');
        $this->travelTo('2027-02-24 06:00:00');
        $bill = $this->pay('growth');

        // 14 of 28 days are left of 1,999.
        $this->assertSame([999.5, 3999.5, 719.91], [$bill->credit, $bill->amount, $bill->tax]);
        $this->assertSame(['2027-02-24', '2027-03-24'], $this->period($bill));
        $this->assertSame(['growth', 4999.0], [agency()->plan->code, Subscription::query()->sole()->amount]);

        // The credit was part of the price, so it is not lost in the next change.
        $this->travelTo('2027-03-10 06:00:00');
        $this->assertSame(2499.5, $this->desk->unused());
    }

    public function test_a_cheaper_plan_waits_until_most_of_the_paid_time_is_used(): void
    {
        $this->paying('scale', 'yearly');
        try {
            $this->desk->checkout($this->plan('growth'), 'monthly', $this->owner());
            $this->fail('A bill of nothing was made.');
        } catch (UserFacing $e) {
            $this->assertStringContainsString('you can change from 23 Jan 2028 on', $e->getMessage());
        }
        $this->travelTo('2028-01-23 06:00:00');
        $this->assertGreaterThan(0, $this->desk->checkout($this->plan('growth'), 'monthly', $this->owner())->amount);
    }

    public function test_a_plan_can_be_cancelled_and_kept_again(): void
    {
        $this->paying();
        $this->nightly('2027-03-06');
        $this->actingAs($this->owner())->post(route('billing.cancel'), ['cancel' => true])->assertSessionHasNoErrors();
        $this->assertSame(0, SubscriptionInvoice::query()->where('status', 'due')->count());
        $this->post(route('billing.cancel'), ['cancel' => false]);
        $this->nightly('2027-03-07');
        $this->assertSame(1, SubscriptionInvoice::query()->where('status', 'due')->count());

        $this->desk->cancelAtPeriodEnd(true);
        $this->nightly('2027-03-10');
        $this->assertSame('cancelled', agency()->status);
        $this->pay('starter');
        $this->assertSame(['active', 'starter'], [agency()->status, agency()->plan->code]);
    }

    public function test_the_trial_ends_and_nothing_is_lost(): void
    {
        $this->agency(status: 'trial');
        $this->lead();
        $this->nightly('2027-02-23');
        $this->assertSame('trial', agency()->status);
        $this->nightly('2027-02-24');
        $this->assertSame('suspended', agency()->status);
        $this->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])->actingAs($this->owner())->get(route('billing.data'))->assertOk()->assertHeader('content-type', 'application/zip');

        $this->travelTo('2027-03-20 06:00:00');
        $this->assertSame(['2027-03-20', '2027-04-20'], $this->period($this->pay('growth')));
        $this->actingAs($this->owner())->get(route('leads.index'))->assertOk();
    }

    public function test_the_owner_hears_by_email_before_and_when_it_closes(): void
    {
        Mail::fake();
        $titles = fn () => Mail::queued(NoticeMail::class, fn ($mail) => $mail->hasTo($this->owner()->email))->map(fn ($mail) => $mail->envelope()->subject)->values()->all();
        $this->agency(status: 'trial');
        foreach (['2027-02-19', '2027-02-20', '2027-02-21', '2027-02-24', '2027-02-25'] as $day) {
            $this->nightly($day);
        }
        $this->assertSame(['Your free trial ends on 24 Feb 2027', 'TravelSetu is closed for '.agency()->name], $titles());

        $this->travelTo('2027-02-26 06:00:00');
        $this->paying();
        foreach (['2027-03-25', '2027-03-26', '2027-03-27', '2027-04-01', '2027-04-02', '2027-04-03'] as $day) {
            $this->nightly($day);
        }
        $this->assertSame(['Your TravelSetu bill is open', 'TravelSetu is closed for '.agency()->name], $titles());
        Mail::queued(NoticeMail::class)->last()->assertSeeInHtml(route('billing.show'))->assertSeeInText('Pay the open invoice');
    }

    public function test_an_address_nobody_confirmed_gets_no_email(): void
    {
        Mail::fake();
        $this->agency(status: 'trial');
        $this->owner()->forceFill(['email_verified_at' => null])->save();
        $this->nightly('2027-02-20');
        Mail::assertNothingQueued();
    }

    public function test_a_plan_that_is_too_small_says_why(): void
    {
        $this->agency();
        $this->member();
        $this->member();
        $this->actingAs($this->owner())->post(route('billing.checkout'), ['plan' => 'starter', 'cycle' => 'monthly'])->assertSessionHasErrors(['form' => 'Starter allows 2 team members and you have 3. Remove some first.']);
        $this->assertSame(0, SubscriptionInvoice::query()->count());
    }

    public function test_money_does_not_open_an_agency_that_we_paused(): void
    {
        $this->paying();
        $agency = agency();
        $bill = $this->desk->checkout($this->plan('scale'), 'monthly', $this->owner());
        app(AgencyDesk::class)->suspend($agency, 'Many spam reports', $admin = $this->platformAdmin());
        $this->enter($agency);
        $this->actingAs($this->owner())->post(route('billing.checkout'), ['plan' => 'scale', 'cycle' => 'monthly'])->assertSessionHasErrors('form');
        $this->desk->markPaid($bill, 'razorpay', 'pay_1');
        $this->enter($agency);
        $this->assertSame(['suspended', 'Many spam reports', 'scale'], [agency()->status, agency()->suspended_reason, agency()->plan->code]);

        app(AgencyDesk::class)->activate(agency(), $admin);
        $this->enter($agency);
        $this->assertSame(['active', null], [agency()->status, agency()->suspended_by]);
        $this->assertSame(2, ActivityLog::query()->where('action', 'platform.change')->count(), 'The owner can see what we did.');
    }

    public function test_the_payment_company_tells_us_and_only_with_the_right_signature(): void
    {
        config(['travelsetu.billing.driver' => 'razorpay', 'travelsetu.billing.razorpay' => ['key' => 'rzp_test_x', 'secret' => 's', 'webhook_secret' => 'hook']]);
        Http::fake(['api.razorpay.com/*' => Http::response(['id' => 'plink_77', 'short_url' => 'https://rzp.io/i/x'])]);
        $this->agency(status: 'trial');
        $bill = $this->desk->checkout($this->plan('growth'), 'monthly', $this->owner());
        Http::assertSent(fn ($request) => $request['amount'] === 589882 && $request['notes']['subscription_invoice_id'] === (string) $bill->id);

        $body = json_encode(['event' => 'payment_link.paid', 'payload' => ['payment_link' => ['entity' => ['id' => 'plink_77']], 'payment' => ['entity' => ['id' => 'pay_9', 'amount' => 589882]]]]);
        $send = fn (string $secret) => $this->call('POST', route('webhooks.billing'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_1', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, $secret)], $body);

        $send('wrong')->assertUnauthorized();
        $this->assertSame('due', $bill->fresh()->status);
        $send('hook')->assertOk();
        $send('hook')->assertOk();
        $this->assertSame(['paid', 'pay_9', 'active'], [$bill->fresh()->status, $bill->fresh()->gateway_payment_id, agency()->fresh()->status]);
    }

    public function test_the_bill_is_a_paper_for_this_agency_only(): void
    {
        $bill = $this->paying();
        $this->actingAs($this->owner())->get(route('billing.invoice', $bill))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->agency();
        $this->actingAs($this->owner())->get(route('billing.invoice', $bill))->assertNotFound();
    }
}
