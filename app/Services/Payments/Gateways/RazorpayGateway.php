<?php

namespace App\Services\Payments\Gateways;

use App\Models\Integration;
use App\Models\Invoice;
use App\Models\PaymentLink;
use App\Services\Payments\PaymentFailed;
use App\Services\Payments\PaymentGateway;
use App\Support\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Razorpay Payment Links. The money goes to the agency's own Razorpay account.
 *
 * Docs: https://razorpay.com/docs/api/payments/payment-links/create-standard.md
 */
class RazorpayGateway implements PaymentGateway
{
    public function createLink(Invoice $invoice, float $amount, Integration $integration): array
    {
        $customer = $invoice->customer;
        $expires = now()->addDays(30);

        $link = $this->call('post', 'payment_links', $integration, [
            'amount' => Money::toMinor($amount), // paise
            'currency' => $invoice->currency,
            'reference_id' => Str::limit($invoice->number, 28, '').'-'.Str::lower(Str::random(8)), // unique, at most 40 characters
            'description' => Str::limit($invoice->title, 200),
            'customer' => array_filter([
                'name' => $customer?->name,
                'email' => $customer?->email,
                'contact' => $customer?->phone_norm ? '+'.$customer->phone_norm : null,
            ]),
            // TravelSetu sends the link and the reminders itself.
            'notify' => ['sms' => false, 'email' => false],
            'reminder_enable' => false,
            'expire_by' => $expires->getTimestamp(),
            'notes' => ['invoice_id' => (string) $invoice->id, 'invoice_number' => $invoice->number],
            'callback_url' => route('public.pay', $invoice->token),
            'callback_method' => 'get',
        ]);

        return ['external_id' => $link['id'], 'url' => $link['short_url'], 'expires_at' => $expires];
    }

    public function cancelLink(PaymentLink $link, Integration $integration): void
    {
        $this->call('post', "payment_links/{$link->external_id}/cancel", $integration);
    }

    public function check(Integration $integration): void
    {
        $this->call('get', 'payment_links', $integration, ['count' => 1]);
    }

    public static function signatureIsValid(string $body, ?string $signature, ?string $secret): bool
    {
        return filled($signature) && filled($secret) && hash_equals(hash_hmac('sha256', $body, $secret), $signature);
    }

    private function call(string $method, string $path, Integration $integration, array $data = []): array
    {
        try {
            $response = Http::baseUrl('https://api.razorpay.com/v1/')
                ->withBasicAuth((string) $integration->credential('key_id'), (string) $integration->credential('key_secret'))
                ->acceptJson()->asJson()->timeout(20)->{$method}($path, $data);
        } catch (ConnectionException) {
            throw new PaymentFailed('Razorpay could not be reached. Try again in a minute.');
        }

        if ($response->failed()) {
            throw new PaymentFailed('Razorpay said: '.($response->json('error.description') ?? "error {$response->status()}"));
        }

        return (array) $response->json();
    }
}
