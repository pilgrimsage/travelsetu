<?php

namespace App\Services\Payments;

use App\Enums\InvoiceStatus;
use App\Exceptions\UserFacing;
use App\Models\Invoice;
use App\Models\Paper;
use App\Models\PaymentAgreement;
use App\Models\Trip;
use App\Models\TripItem;
use App\Models\User;
use App\Support\Images;
use App\Support\Money;
use App\Support\Pdf;
use App\Support\Sequence;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Vouchers, proforma invoices and tax invoices. Everything printed is copied
 * into "snapshot" when a paper is issued, so later edits never change it.
 */
class Papers
{
    public const KINDS = ['voucher' => 'Booking voucher', 'proforma' => 'Proforma invoice', 'tax_invoice' => 'Tax invoice'];

    public const LOOKS = ['classic' => 'Classic', 'minimal' => 'Minimal', 'duotone' => 'Duotone', 'bold' => 'Bold'];

    public function __construct(private readonly Tax $tax, private readonly Terms $terms, private readonly Ledger $ledger) {}

    /** Which papers a trip can have now, with the reason when it can't. */
    public function available(Trip $trip): array
    {
        $trip->loadMissing(['invoices', 'papers']);
        $live = $trip->papers->whereNull('voided_at')->sortByDesc('id')->keyBy('kind');

        return collect(self::KINDS)->map(fn (string $label, string $kind) => [
            'kind' => $kind, 'label' => $label, 'paper' => ($paper = $live->get($kind)) ? $this->brief($paper) : null, 'blocked' => $this->whyNot($trip, $kind),
        ])->values()->all();
    }

    public function whyNot(Trip $trip, string $kind): ?string
    {
        $invoices = $trip->invoices->where('status', '<>', InvoiceStatus::Cancelled);

        return match ($kind) {
            'voucher' => $invoices->contains(fn (Invoice $i) => in_array($i->kind, ['advance', 'full'], true) && $i->isPaid()) ? null : 'Ready once the advance is paid.',
            'proforma' => $invoices->contains(fn (Invoice $i) => $i->status !== InvoiceStatus::Draft) ? null : 'Ready once an invoice is sent.',
            'tax_invoice' => ! agency()->allows('payments.gst') ? 'GST invoices are not part of your plan.'
                : (! agency()->setting('tax.enabled') ? 'GST is switched off in Settings.'
                : ($invoices->isNotEmpty() && $invoices->every(fn (Invoice $i) => $i->isPaid()) ? null : 'Ready once everything is paid.')),
        };
    }

    /** Issue a paper, or return the one that is already out. */
    public function issue(Trip $trip, string $kind, ?User $by = null): Paper
    {
        $trip->load(['invoices', 'papers']);
        $current = $trip->papers->where('kind', $kind)->whereNull('voided_at')->sortByDesc('id')->first();
        if ($current !== null) {
            return $current;
        }
        if ($why = $this->whyNot($trip, $kind)) {
            throw new UserFacing(self::KINDS[$kind].' is not ready. '.$why);
        }

        $summary = $this->ledger->summary($trip);

        return Paper::query()->create([
            'trip_id' => $trip->id, 'kind' => $kind, 'number' => $this->number($kind), 'issued_on' => agency()->today(),
            'amount' => Money::subtract($summary['charged'], $summary['credited']), 'snapshot' => $this->snapshot($trip, $kind, $summary), 'created_by' => $by?->id,
        ]);
    }

    /** Replace a voucher or proforma after the trip has changed. */
    public function reissue(Paper $paper, ?User $by = null): Paper
    {
        if ($paper->kind === 'tax_invoice') {
            throw new UserFacing('A tax invoice can\'t be replaced. Your accountant should issue a credit note.');
        }
        $paper->update(['voided_at' => now()]);

        return $this->issue($paper->trip, $paper->kind, $by);
    }

    public function pdf(Paper $paper): string
    {
        return Pdf::render('pdf.paper', [
            'paper' => $paper, 'title' => self::KINDS[$paper->kind], 'data' => $paper->snapshot,
            'logo' => ($paper->snapshot['look']['show_logo'] ?? true) ? Images::inline($paper->snapshot['agency']['logo_path'] ?? null) : null,
            'money' => fn (float|int|null $amount) => agency()->money($amount, $paper->snapshot['currency']),
        ]);
    }

    public function agreementPdf(PaymentAgreement $agreement): string
    {
        return Pdf::render('pdf.agreement', ['agreement' => $agreement, 'intact' => $this->terms->isIntact($agreement)]);
    }

    /** Every line of the ledger on one page, for the traveller or an accountant. */
    public function statementPdf(Trip $trip): string
    {
        $look = agency()->setting('paper');

        return Pdf::render('pdf.statement', [
            'trip' => $trip->loadMissing('customer'), 'lines' => $this->ledger->lines($trip), 'summary' => $this->ledger->summary($trip), 'look' => $look,
            'logo' => $look['show_logo'] ? Images::inline(agency()->logo_path) : null, 'money' => fn (float|int|null $amount) => agency()->money($amount, $trip->currency),
        ]);
    }

    /** A link the traveller can open without signing in. It stops working after 60 days. */
    public function link(Paper $paper): string
    {
        return URL::temporarySignedRoute('public.paper', now()->addDays(60), ['agency' => agency()->id, 'paper' => $paper->id]);
    }

    public function fileName(Paper $paper): string
    {
        return Str::slug(self::KINDS[$paper->kind].' '.$paper->number).'.pdf';
    }

    public function brief(Paper $paper): array
    {
        return ['id' => $paper->id, 'kind' => $paper->kind, 'number' => $paper->number, 'issued_on' => $paper->issued_on->toDateString(), 'amount' => $paper->amount];
    }

    private function number(string $kind): string
    {
        $agency = agency();
        $next = fn (string $key, string $period = '') => str_pad((string) Sequence::next($key, $period), 4, '0', STR_PAD_LEFT);

        return match ($kind) {
            'voucher' => "{$agency->prefix}-{$agency->setting('payments.voucher_prefix')}-".$next('voucher'),
            'proforma' => "{$agency->prefix}-{$agency->setting('payments.proforma_prefix')}-".$next('proforma'),
            // GST invoice numbers run without gaps inside one financial year.
            'tax_invoice' => "{$agency->prefix}/".Sequence::financialYear().'/'.$next('tax_invoice', Sequence::financialYear()),
        };
    }

    private function snapshot(Trip $trip, string $kind, array $summary): array
    {
        $agency = agency();
        $trip->loadMissing(['customer', 'items', 'payments.invoice', 'travellers', 'ledgerEntries']);
        $total = Money::subtract($summary['charged'], $summary['credited']);
        $withTcs = $trip->invoices->where('status', '<>', InvoiceStatus::Cancelled)->where('tcs', '>', 0);
        // Hotels and drivers see the voucher, so it never shows a PAN.
        $pan = $kind === 'voucher' || $withTcs->isEmpty() ? null : $trip->customer->taxPan();

        return [
            'agency' => [
                'name' => $agency->name, 'address' => $agency->addressLines(), 'phone' => $agency->support_phone, 'email' => $agency->support_email,
                'website' => $agency->website, 'gstin' => $agency->gstin, 'pan' => $agency->pan, 'logo_path' => $agency->logo_path,
            ],
            'look' => $agency->setting('paper'),
            'customer' => [
                'name' => $trip->customer->company ?: $trip->customer->name, 'contact' => $trip->customer->name, 'phone' => $trip->customer->phone,
                'email' => $trip->customer->email, 'address' => array_values(array_filter([$trip->customer->address, $trip->customer->city, $trip->customer->state])), 'gstin' => $trip->customer->gstin,
                'pan' => $pan === null ? null : Crypt::encryptString($pan),
            ],
            'trip' => [
                'ref' => $trip->ref, 'title' => $trip->title, 'destination' => $trip->destination, 'starts_on' => $trip->starts_on->toDateString(), 'ends_on' => $trip->ends_on->toDateString(),
                'duration' => $trip->durationLabel(), 'adults' => $trip->adults, 'children' => $trip->children, 'travellers' => $trip->travellers->pluck('name')->all(),
            ],
            'items' => $trip->items->where('status', '<>', 'cancelled')->map(fn (TripItem $item) => [
                'kind' => $item->kind->label(), 'name' => $item->name, 'date' => $item->happensOn()?->toDateString(),
                'status' => $item->isConfirmed() ? 'Booked' : 'To be confirmed', 'reference' => $item->isConfirmed() ? $item->reference : null,
            ])->values()->all(),
            'currency' => $trip->currency,
            'lines' => [
                ['label' => "{$trip->title}, {$trip->durationLabel()}, {$trip->people()} travellers", 'amount' => $trip->total],
                ...$trip->ledgerEntries->where('tag', '<>', 'paid_back')->map(fn ($entry) => ['label' => $entry->note ?: Ledger::TAGS[$entry->tag]['label'], 'amount' => $entry->direction === 'debit' ? $entry->amount : -$entry->amount])->all(),
            ],
            // GST is on the price only. TCS is income tax of the traveller, so there is no GST on it.
            'tax' => $this->tax->split(Money::subtract($total, $summary['tcs']), $trip->customer),
            'tcs' => $withTcs->isEmpty() ? null : [
                'amount' => $summary['tcs'], 'rate' => $withTcs->pluck('tcs_percent')->unique()->map(Tcs::rate(...))->implode(' and '), 'law' => Tcs::LAW,
            ],
            'total' => $total,
            'paid' => $summary['paid'],
            'balance' => $summary['balance'],
            'payments' => $trip->payments->map(fn ($payment) => ['date' => $payment->paid_at->setTimezone($agency->timezone)->toDateString(), 'method' => Cashier::METHODS[$payment->method] ?? $payment->method, 'reference' => $payment->reference ?? $payment->gateway_payment_id, 'amount' => $payment->amount])->all(),
            'due' => $trip->invoices->whereIn('status', [InvoiceStatus::Draft, InvoiceStatus::Sent])->map(fn (Invoice $invoice) => ['label' => $invoice->title, 'amount' => $invoice->amount, 'due_on' => $invoice->due_on?->toDateString()])->values()->all(),
            'terms_line' => $agency->setting('payments.invoice_terms'),
            'terms' => $this->terms->current()->lines,
        ];
    }
}
