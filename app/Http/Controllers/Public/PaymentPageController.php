<?php

namespace App\Http\Controllers\Public;

use App\Enums\InvoiceStatus;
use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\Invoice;
use App\Models\PaymentLink;
use App\Services\Leads\LeadTimeline;
use App\Services\Payments\BankTransfers;
use App\Services\Payments\Cashier;
use App\Services\Payments\GatewayManager;
use App\Services\Payments\Invoices;
use App\Services\Payments\Papers;
use App\Services\Payments\Tcs;
use App\Services\Payments\TcsDesk;
use App\Services\Payments\Terms;
use App\Support\Pan;
use App\Support\Tenancy\PublicLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Where a traveller pays an invoice. They read the terms and type their name
 * first. The proof of that is saved before any money moves.
 */
class PaymentPageController extends Controller
{
    public function __construct(private readonly PublicLink $links, private readonly Invoices $invoices, private readonly Terms $terms, private readonly GatewayManager $gateways, private readonly LeadTimeline $timeline) {}

    public function show(Request $request, string $token, Papers $papers, Tcs $tcs): Response
    {
        $invoice = $this->links->record(Invoice::class, $token)->load(['trip.papers', 'customer', 'payments']);
        $gateway = $this->gateways->current();
        $bank = $gateway === null ? BankAccount::query()->orderByDesc('is_primary')->orderBy('id')->first() : null;
        $terms = $this->terms->current();
        $voucher = $invoice->isPaid() ? $invoice->trip?->papers->where('kind', 'voucher')->whereNull('voided_at')->sortByDesc('id')->first() : null;

        return Inertia::render('public/Pay', [
            'meta' => ['title' => "{$invoice->title}, ".agency()->name, 'description' => agency()->money($this->invoices->remaining($invoice), $invoice->currency).($invoice->due_on ? ', due '.$invoice->due_on->format('j M Y') : '')],
            'invoice' => [
                'token' => $invoice->token, 'number' => $invoice->number, 'kind' => $invoice->kind, 'title' => $invoice->title, 'amount' => $invoice->amount, 'remaining' => $this->invoices->remaining($invoice),
                'currency' => $invoice->currency, 'due_on' => $invoice->due_on?->toDateString(), 'status' => $invoice->displayStatus(), 'paid_at' => $invoice->paid_at,
            ],
            'tcs' => $invoice->tcs > 0 ? [
                'price' => $invoice->price(), 'amount' => $invoice->tcs, 'rate' => Tcs::rate($invoice->tcs_percent),
                // With a PAN the rate goes down, as long as nothing is paid on this invoice.
                'with_pan' => $tcs->asksPan($invoice) ? Tcs::rate((float) agency()->setting('tcs.percent')) : null,
            ] : null,
            'trip' => $invoice->trip ? ['title' => $invoice->trip->title, 'starts_on' => $invoice->trip->starts_on->toDateString(), 'duration' => $invoice->trip->durationLabel(), 'people' => $invoice->trip->people(), 'url' => $invoice->isPaid() ? route('public.trip', $invoice->trip->portal_token) : null] : null,
            'name' => $invoice->customer?->name,
            'terms' => ['version' => $terms->version, 'lines' => $terms->lines],
            'way' => $gateway !== null ? 'gateway' : ($bank ? 'transfer' : null),
            'practice' => $gateway !== null && $gateway[2] === 'sandbox',
            'bank' => $bank?->lines(),
            'told' => $bank ? $invoice->agreements()->where('method', 'bank_transfer')->latest('id')->value('agreed_at') : null,
            'receipts' => $invoice->payments->map(fn ($p) => ['id' => $p->id, 'amount' => $p->amount, 'currency' => $p->currency, 'method' => Cashier::METHODS[$p->method] ?? $p->method, 'paid_at' => $p->paid_at, 'reference' => $p->reference ?? $p->gateway_payment_id])->values(),
            'voucher' => $voucher ? $papers->link($voucher) : null,
            // The gateway sends people back here before its message to us arrives.
            'waiting' => ! $invoice->isPaid() && $request->query('razorpay_payment_link_status') === 'paid',
        ]);
    }

    /** The traveller adds their PAN, so less TCS is due. A PAN that is already known can't be changed here. */
    public function pan(Request $request, string $token, Tcs $tcs, TcsDesk $desk): RedirectResponse
    {
        $invoice = $this->open($token);
        if (! $tcs->asksPan($invoice)) {
            throw new UserFacing('We already have a PAN for this trip. Please write to us if it has to change.');
        }
        $request->merge(['pan' => Pan::clean($request->input('pan'))]);
        $data = $request->validate(['pan' => ['required', 'regex:'.Pan::PATTERN]], ['pan.required' => 'Type your PAN.', 'pan.regex' => Pan::MESSAGE]);
        $desk->rememberPan($invoice->customer, $data['pan']);
        if ($invoice->lead) {
            $this->timeline->add($invoice->lead, 'money', 'PAN added on the payment page', 'The TCS on open invoices was worked out again.', $invoice);
        }

        return $this->done('Thank you. The amount is lower now.');
    }

    public function pay(Request $request, string $token, BankTransfers $transfers): HttpResponse
    {
        $invoice = $this->open($token);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'], 'agree' => ['accepted'], 'way' => ['required', Rule::in(['gateway', 'transfer'])], 'reference' => ['nullable', 'string', 'max:60'],
            'seen' => ['required', 'array:amount,terms'], 'seen.amount' => ['required', 'numeric'], 'seen.terms' => ['required', 'integer'],
            'device' => ['nullable', 'array:screen,timezone,language,platform'], 'device.*' => ['nullable', 'string', 'max:80'],
        ], ['name.required' => 'Type your full name.', 'name.min' => 'Type your full name.', 'agree.accepted' => 'Tick the box to agree to the terms.']);
        $amount = $this->invoices->remaining($invoice);
        // They agree to what was on their screen, so it has to be what is true now.
        if (abs($amount - (float) $data['seen']['amount']) >= 0.01 || $this->terms->current()->version !== (int) $data['seen']['terms']) {
            throw new UserFacing('The amount or the terms changed while this page was open. Please read them again.');
        }

        if ($data['way'] === 'transfer') {
            $agreement = $this->terms->agree($invoice, $data['name'], $amount, 'bank_transfer', $data['device'] ?? [], $request);
            $transfers->tell($invoice, $agreement, $data['reference'] ?? null);

            return $this->done('Thank you. We check our bank account and send you a receipt.');
        }

        // The gateway page is made first. Without it there is nothing to agree to.
        $link = $this->invoices->gatewayLink($invoice) ?? throw new UserFacing('Online payment is not open right now. Please write to us.');
        $this->terms->agree($invoice, $data['name'], $amount, null, $data['device'] ?? [], $request);

        return Inertia::location($link->url);
    }

    /** The pretend payment page. Only for links the practice gateway made. */
    public function sandbox(string $token, string $link): Response
    {
        [$invoice, $link] = $this->practice($token, $link);

        return Inertia::render('public/PaySandbox', [
            'meta' => ['title' => 'Practice payment'], 'link' => ['id' => $link->external_id, 'amount' => $link->amount, 'status' => $link->status], 'invoice' => ['token' => $invoice->token, 'number' => $invoice->number, 'title' => $invoice->title, 'currency' => $invoice->currency],
        ]);
    }

    public function confirmSandbox(Request $request, string $token, string $link, Cashier $cashier): RedirectResponse
    {
        [$invoice, $link] = $this->practice($token, $link);
        $data = $request->validate(['method' => ['required', Rule::in(['upi', 'card', 'netbanking'])], 'works' => ['required', 'boolean']]);
        if (! $data['works']) {
            return redirect()->route('public.pay', $invoice->token)->with('error', 'The payment did not go through. No money was taken. You can try again.');
        }
        if ($link->status !== 'created') {
            throw new UserFacing('This payment link is closed.');
        }
        $cashier->record($invoice, $link->amount, $data['method'], ['gateway' => 'sandbox', 'gateway_payment_id' => "pay_{$link->external_id}", 'reference' => 'PRACTICE-'.$link->id]);
        $link->update(['status' => 'paid']);

        return redirect()->route('public.pay', $invoice->token)->with('success', 'Payment received. Thank you.');
    }

    private function open(string $token): Invoice
    {
        $invoice = $this->links->record(Invoice::class, $token);
        if (! in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Sent], true)) {
            throw new UserFacing($invoice->isPaid() ? 'This invoice is already paid.' : 'This invoice was cancelled.');
        }

        return $invoice;
    }

    /** @return array{0: Invoice, 1: PaymentLink} */
    private function practice(string $token, string $id): array
    {
        $invoice = $this->links->record(Invoice::class, $token);

        abort_unless(($this->gateways->current()[2] ?? null) === 'sandbox', 404);

        return [$invoice, $invoice->links()->where('gateway', 'sandbox')->where('external_id', $id)->firstOrFail()];
    }
}
