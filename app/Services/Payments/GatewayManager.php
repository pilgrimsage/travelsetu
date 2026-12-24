<?php

namespace App\Services\Payments;

use App\Models\Integration;
use App\Services\Payments\Gateways\RazorpayGateway;
use App\Services\Payments\Gateways\SandboxGateway;

/**
 * Finds the gateway an agency collects money with.
 */
class GatewayManager
{
    /** @var array<string, class-string<PaymentGateway>> */
    private const GATEWAYS = ['razorpay' => RazorpayGateway::class];

    /** @return array{0: PaymentGateway, 1: Integration, 2: string}|null null when nothing is connected */
    public function current(): ?array
    {
        $integration = Integration::for('razorpay');

        if ($integration === null || ! $integration->isUsable() || ! agency()->allows('payments.gateway')) {
            return null;
        }

        return $integration->isSandbox()
            ? [app(SandboxGateway::class), $integration, 'sandbox']
            : [app(self::GATEWAYS['razorpay']), $integration, 'razorpay'];
    }

    public function live(string $provider): ?PaymentGateway
    {
        return isset(self::GATEWAYS[$provider]) ? app(self::GATEWAYS[$provider]) : null;
    }
}
