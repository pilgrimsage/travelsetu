<?php

namespace App\Services\Payments\Gateways;

use App\Models\Integration;
use App\Models\Invoice;
use App\Models\PaymentLink;
use App\Services\Payments\PaymentGateway;
use Illuminate\Support\Str;

/**
 * A pretend gateway. Its payment page is part of TravelSetu and no money
 * moves. Used for demos, tests and agencies without Razorpay keys.
 */
class SandboxGateway implements PaymentGateway
{
    public function createLink(Invoice $invoice, float $amount, Integration $integration): array
    {
        $id = 'sandbox_'.Str::random(20);

        return ['external_id' => $id, 'url' => route('public.pay.sandbox', ['token' => $invoice->token, 'link' => $id]), 'expires_at' => now()->addDays(30)];
    }

    public function cancelLink(PaymentLink $link, Integration $integration): void {}

    public function check(Integration $integration): void {}
}
