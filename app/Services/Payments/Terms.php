<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\PaymentAgreement;
use App\Models\TermsVersion;
use App\Services\Activity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Payment terms and the proof that a traveller agreed to them. Old versions are
 * kept, because each agreement points at the exact text that was shown.
 */
class Terms
{
    public function current(): TermsVersion
    {
        return TermsVersion::query()->latest('version')->firstOrFail();
    }

    /** @param array<int, string> $lines */
    public function publish(array $lines): TermsVersion
    {
        $lines = array_values(array_filter(array_map('trim', $lines)));
        $current = $this->current();
        if ($current->lines === $lines) {
            return $current;
        }

        $version = TermsVersion::query()->create(['version' => $current->version + 1, 'lines' => $lines, 'published_by' => Auth::id()]);
        Activity::log('terms.published', "Payment terms version {$version->version} is live.", $version);

        return $version;
    }

    /** Save what the traveller agreed to. Called before any money moves. */
    public function agree(Invoice $invoice, string $name, float $amount, ?string $method, array $device, Request $request): PaymentAgreement
    {
        $terms = $this->current();
        $agreedAt = now()->startOfSecond();
        $record = [
            'invoice' => $invoice->number, 'name' => $name, 'amount' => number_format($amount, 2, '.', ''), 'terms_version' => $terms->version,
            'terms' => $terms->lines, 'agreed_at' => $agreedAt->toIso8601String(),
        ];

        return PaymentAgreement::query()->create([
            'invoice_id' => $invoice->id,
            'terms_version_id' => $terms->id,
            'name' => $name,
            'amount' => $amount,
            'method' => $method,
            'terms' => $terms->lines,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
            'device' => $device,
            'checksum' => self::checksum($record),
            'agreed_at' => $agreedAt,
        ]);
    }

    /** True while the stored record still matches what was agreed. */
    public function isIntact(PaymentAgreement $agreement): bool
    {
        return hash_equals($agreement->checksum, self::checksum([
            'invoice' => $agreement->invoice->number, 'name' => $agreement->name, 'amount' => number_format($agreement->amount, 2, '.', ''),
            'terms_version' => $agreement->termsVersion?->version, 'terms' => $agreement->terms, 'agreed_at' => $agreement->agreed_at->toIso8601String(),
        ]));
    }

    private static function checksum(array $record): string
    {
        return hash_hmac('sha256', json_encode($record, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), config('app.key'));
    }
}
