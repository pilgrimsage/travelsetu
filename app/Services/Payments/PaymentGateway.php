<?php

namespace App\Services\Payments;

use App\Models\Integration;
use App\Models\Invoice;
use App\Models\PaymentLink;

/**
 * Collects money for an invoice through an outside service. Add a gateway by
 * writing a class for this contract and listing it in GatewayManager.
 */
interface PaymentGateway
{
    /**
     * Make a page where the traveller can pay.
     *
     * @return array{external_id: string, url: string, expires_at: ?\DateTimeInterface}
     *
     * @throws PaymentFailed
     */
    public function createLink(Invoice $invoice, float $amount, Integration $integration): array;

    /** @throws PaymentFailed */
    public function cancelLink(PaymentLink $link, Integration $integration): void;

    /**
     * Make a harmless call to prove the saved keys work.
     *
     * @throws PaymentFailed
     */
    public function check(Integration $integration): void;
}
