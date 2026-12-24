<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Integration;
use App\Models\PaymentLink;
use App\Models\SubscriptionInvoice;
use App\Services\Billing\BillingDesk;
use App\Services\Payments\Cashier;
use App\Services\Payments\Gateways\RazorpayGateway;
use App\Services\Webhooks\WebhookLog;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Money that has arrived. Each agency has its own address and its own webhook
 * secret. Plan payments to TravelSetu use a separate address.
 *
 * Docs: https://razorpay.com/docs/webhooks/payment-links.md
 */
class RazorpayWebhookController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly WebhookLog $log) {}

    public function agency(Request $request, string $key, Cashier $cashier): JsonResponse
    {
        $integration = $this->context->system(fn () => Integration::query()->where('provider', 'razorpay')->where('webhook_key', $key)->first());
        abort_if($integration === null, 404);
        abort_unless(RazorpayGateway::signatureIsValid($request->getContent(), $request->header('X-Razorpay-Signature'), $integration->credential('webhook_secret')), 401);

        $this->context->run($integration->agency_id, fn () => $integration->webhookArrived());
        $this->context->run($integration->agency_id, fn () => $this->log->once('razorpay', $this->eventId($request), $request->input('event'), $request->all(), function () use ($request, $cashier) {
            $link = PaymentLink::query()->with('invoice')->where('gateway', 'razorpay')->where('external_id', $request->input('payload.payment_link.entity.id'))->first();
            $payment = $request->input('payload.payment.entity');

            if ($request->input('event') !== 'payment_link.paid' || $link === null || ! is_array($payment)) {
                return false;
            }
            $cashier->record($link->invoice, Money::fromMinor((int) $payment['amount']), $this->method((string) ($payment['method'] ?? '')), ['gateway' => 'razorpay', 'gateway_payment_id' => $payment['id'], 'reference' => $payment['id']]);
            $link->update(['status' => 'paid']);

            return true;
        }));

        return response()->json(['ok' => true]);
    }

    public function billing(Request $request, BillingDesk $billing): JsonResponse
    {
        abort_unless(RazorpayGateway::signatureIsValid($request->getContent(), $request->header('X-Razorpay-Signature'), config('travelsetu.billing.razorpay.webhook_secret')), 401);

        $id = $request->input('payload.payment_link.entity.id');
        $invoice = $id === null ? null : $this->context->system(fn () => SubscriptionInvoice::query()->where('gateway_link_id', $id)->first());

        if ($invoice !== null) {
            $this->context->run($invoice->agency_id, fn () => $this->log->once('razorpay-billing', $this->eventId($request), $request->input('event'), $request->all(), function () use ($request, $billing, $invoice) {
                if ($request->input('event') !== 'payment_link.paid') {
                    return false;
                }
                $billing->markPaid($invoice, 'razorpay', $request->input('payload.payment.entity.id'));

                return true;
            }));
        }

        return response()->json(['ok' => true]);
    }

    private function eventId(Request $request): string
    {
        return $request->header('X-Razorpay-Event-Id') ?? sha1($request->getContent());
    }

    private function method(string $method): string
    {
        return ['upi' => 'upi', 'card' => 'card', 'emi' => 'card', 'netbanking' => 'netbanking', 'wallet' => 'wallet'][$method] ?? 'other';
    }
}
