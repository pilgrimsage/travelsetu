<?php

namespace App\Http\Controllers\App;

use App\Enums\Channel;
use App\Enums\InvoiceStatus;
use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\Paper;
use App\Models\Payment;
use App\Models\PaymentAgreement;
use App\Models\ProfitLine;
use App\Models\Trip;
use App\Models\TripItem;
use App\Models\User;
use App\Services\Activity;
use App\Services\Payments\Cashier;
use App\Services\Payments\Invoices;
use App\Services\Payments\Ledger;
use App\Services\Payments\Papers;
use App\Services\Payments\PaymentBoard;
use App\Services\Payments\ProfitSheet;
use App\Services\Payments\Tax;
use App\Services\Payments\Tcs;
use App\Services\Payments\TcsDesk;
use App\Services\Trips\TravelPack;
use App\Services\Trips\TripFolder;
use App\Support\DateRange;
use App\Support\Download;
use App\Support\Money;
use App\Support\Pan;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** Invoices, money received, the ledger, papers and what the agency keeps. */
class PaymentController extends Controller
{
    public function __construct(private readonly Invoices $invoices, private readonly Papers $papers, private readonly Ledger $ledger) {}

    public function index(Request $request, PaymentBoard $board, Tax $tax, TcsDesk $tcs): Response
    {
        $view = in_array($request->query('view'), ['invoices', 'received'], true) ? $request->query('view') : 'schedule';
        $list = in_array($request->query('list'), PaymentBoard::LISTS, true) ? $request->query('list') : null;
        $status = in_array($request->query('status'), ['draft', 'sent', 'overdue', 'paid', 'cancelled'], true) ? $request->query('status') : null;
        $search = trim((string) $request->query('q'));
        $range = DateRange::fromRequest($request, 'all');
        $byPerson = fn ($q) => $q->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->whereHas('customer', fn ($q) => $q->whereLike('name', "%{$search}%"))->orWhereHas('trip', fn ($q) => $q->whereLike('title', "%{$search}%"))));

        return Inertia::render('payments/Index', [
            'view' => $view, 'list' => $list, 'status' => $status, 'q' => $search, 'range' => $range->toArray(),
            'amounts' => fn () => $board->amounts(),
            'trips' => fn () => $view === 'schedule' ? $board->trips($list, $search) : null,
            'invoices' => fn () => $view === 'invoices' ? $byPerson(Invoice::query())->with(['customer', 'trip', 'payments'])
                ->when($status === 'overdue', fn ($q) => $q->where('status', 'sent')->where('due_on', '<', agency()->today()))
                ->when($status === 'sent', fn ($q) => $q->where('status', 'sent')->where(fn ($q) => $q->whereNull('due_on')->orWhere('due_on', '>=', agency()->today())))
                ->when(in_array($status, ['draft', 'paid', 'cancelled'], true), fn ($q) => $q->where('status', $status))
                ->latest('id')->paginate(15)->withQueryString()->through(fn (Invoice $invoice) => $this->invoice($invoice) + ['customer' => $invoice->customer?->name, 'trip' => $invoice->trip?->title, 'gst' => $tax->split($invoice->price(), $invoice->customer)['tax']]) : null,
            'received' => fn () => $view === 'received' ? $range->onTime($byPerson(Payment::query()), 'paid_at')->with(['customer', 'trip', 'invoice', 'recorder'])
                ->latest('paid_at')->paginate(15)->withQueryString()->through(fn (Payment $payment) => Present::payment($payment) + ['trip_id' => $payment->trip_id, 'customer' => $payment->customer?->name, 'trip' => $payment->trip?->title]) : null,
            'receivedTotal' => fn () => $view === 'received' ? (float) $range->onTime($byPerson(Payment::query()), 'paid_at')->sum('amount') : null,
            'tcsTotal' => fn () => $view === 'received' ? $tcs->collectedIn($range) : null,
            'style' => fn () => ['looks' => Papers::LOOKS, 'kinds' => Papers::KINDS, 'now' => agency()->setting('paper')],
        ]);
    }

    public function export(Request $request, Tax $tax, TcsDesk $tcs): FileResponse
    {
        if ($request->query('view') === 'tcs') {
            $rows = $tcs->register(DateRange::fromRequest($request, 'all'));

            return Download::sheet([
                ['Received', 'Customer', 'PAN', 'Trip', 'Destination', 'Invoice', 'Amount received', 'TCS rate %', 'TCS in it', 'Pay to the government by'],
                ...$rows->map(array_values(...))->all(),
                ['Total', null, null, null, null, null, Money::sum($rows->pluck('amount')), null, Money::sum($rows->pluck('tcs'))],
            ], 'TCS', 'tcs-collected');
        }
        if ($request->query('view') === 'received') {
            $rows = DateRange::fromRequest($request, 'all')->onTime(Payment::query(), 'paid_at')->with(['customer', 'trip', 'invoice'])->oldest('paid_at')->get()
                ->map(fn (Payment $p) => [$p->paid_at->timezone(agency()->timezone)->format('Y-m-d H:i'), $p->invoice->number, $p->customer?->name, $p->trip?->title, $p->amount, $p->tcs, $p->currency, Cashier::METHODS[$p->method] ?? $p->method, $p->reference ?? $p->gateway_payment_id])->all();

            return Download::sheet([['Received', 'Invoice', 'Customer', 'Trip', 'Amount', 'TCS in it', 'Currency', 'Method', 'Reference'], ...$rows], 'Money received', 'money-received');
        }
        $rows = Invoice::query()->with(['customer', 'trip', 'payments'])->oldest('id')->get()->map(function (Invoice $i) use ($tax) {
            $gst = $tax->split($i->price(), $i->customer);

            return [$i->number, $i->customer?->name, $i->customer?->gstin, $i->trip?->title, ucfirst($i->kind), $i->amount, $gst['taxable'], $gst['tax'], $i->tcs, $i->currency, ucfirst($i->displayStatus()), $i->due_on?->toDateString(), (float) $i->payments->sum('amount')];
        })->all();

        return Download::sheet([['Invoice', 'Customer', 'GSTIN', 'Trip', 'For', 'Amount', 'Before GST', 'GST', 'TCS', 'Currency', 'Status', 'Due', 'Received'], ...$rows], 'Invoices', 'invoices');
    }

    public function show(Request $request, Trip $trip, ProfitSheet $profit, TravelPack $pack, TripFolder $folder, Tcs $tcs): Response
    {
        $trip->load(['customer', 'invoices.payments', 'invoices.agreements', 'payments.invoice', 'payments.recorder', 'ledgerEntries.author', 'papers', 'items', 'profitLines']);
        $summary = $this->ledger->summary($trip);
        $invoiced = Money::sum($trip->invoices->where('status', '<>', InvoiceStatus::Cancelled)->pluck('amount'));

        return Inertia::render('payments/Show', [
            'view' => in_array($request->query('view'), ['invoices', 'profit', 'customer'], true) ? $request->query('view') : 'ledger',
            'trip' => fn () => Present::trip($trip) + ['cancel_reason' => $trip->cancel_reason],
            'customer' => fn () => $trip->customer->only(['id', 'name', 'phone', 'email', 'company', 'gstin', 'address', 'city', 'state', 'country']) + ['pan' => $trip->customer->taxPan()],
            'summary' => $summary + ['uninvoiced' => max(0, Money::subtract($summary['charged'], $summary['credited'], $invoiced))],
            'tcs' => fn () => [
                'collects' => $trip->collects_tcs, 'note' => $trip->tcs_note, 'amount' => $summary['tcs'], 'received' => Money::sum($trip->payments->pluck('tcs')),
                'is_on' => $tcs->isOn(), 'abroad' => $trip->destination_type !== 'domestic', 'counted' => $tcs->countedPart(), 'law' => Tcs::LAW,
                'percent' => $tcs->percentFor($trip->customer), 'percent_with_pan' => (float) agency()->setting('tcs.percent'),
            ],
            'lines' => fn () => $this->ledger->lines($trip),
            'tags' => collect(Ledger::TAGS)->map(fn (array $tag, string $key) => ['key' => $key] + $tag)->values()->all(),
            'invoices' => fn () => $trip->invoices->sortBy('id')->values()->map(fn (Invoice $invoice) => $this->invoice($invoice) + ['agreements' => $invoice->agreements->map(fn (PaymentAgreement $a) => ['id' => $a->id, 'name' => $a->name, 'at' => $a->agreed_at])->all()])->all(),
            'payments' => fn () => $trip->payments->map(Present::payment(...))->all(),
            'papers' => fn () => $this->papers->available($trip),
            'oldPapers' => fn () => $trip->papers->whereNotNull('voided_at')->sortByDesc('id')->map(fn (Paper $paper) => $this->papers->brief($paper) + ['label' => Papers::KINDS[$paper->kind]])->values()->all(),
            // Cost and profit are for people who may check payments, never for the whole team.
            'profit' => fn () => $request->user()->accessLevel('payments')->value >= 3 ? $profit->for($trip) + [
                'package' => ['cost' => $trip->package_cost, 'sell' => $trip->package_sell ?? $trip->total],
                'items' => $trip->items->where('status', '<>', 'cancelled')->map(fn (TripItem $item) => ['id' => $item->id, 'kind' => $item->kind->value, 'name' => $item->name, 'vendor' => $item->vendor, 'cost' => $item->cost, 'sell' => $item->sell])->values()->all(),
                'by_hand' => $trip->profitLines->where('is_hidden', false)->map(fn (ProfitLine $line) => $line->only(['id', 'label', 'cost', 'sell']))->values()->all(),
            ] : null,
            'team' => fn () => User::query()->where('is_active', true)->orderBy('name')->get()->map(Present::person(...))->all(),
            'folder' => Inertia::optional(fn () => $folder->open($trip, $request->user())),
            'sending' => Inertia::optional(fn () => [
                'text' => "Hi {$trip->customer->firstName()}, here are your papers for {$trip->title}. Reply here if anything looks wrong.", 'papers' => $pack->contents($trip),
                'channels' => array_values(array_filter([filled($trip->customer->phone) ? 'whatsapp' : null, filled($trip->customer->email) ? 'email' : null])),
            ]),
        ]);
    }

    public function storeInvoice(Request $request, Trip $trip): RedirectResponse
    {
        $data = $request->validate(['title' => ['nullable', 'string', 'max:120'], 'kind' => ['required', Rule::in(['advance', 'balance', 'full', 'extra'])], 'price' => ['required', 'numeric', 'min:1', 'max:999999999'], 'due_on' => ['required', 'date', 'after_or_equal:'.agency()->today()->toDateString()]],
            ['due_on.after_or_equal' => 'The due date is already over.']);
        $invoice = $this->invoices->make($trip, $data['kind'], Money::round($data['price']), CarbonImmutable::parse($data['due_on']), $request->user(), $data['title'] ?? null);

        return $this->done("Invoice {$invoice->number} is ready. Send it when you like.");
    }

    public function updateInvoice(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->invoices->change($invoice, $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:180'], 'price' => ['sometimes', 'required', 'numeric', 'min:1', 'max:999999999'], 'due_on' => ['sometimes', 'required', 'date'], 'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]));

        return $this->done('Saved.');
    }

    public function sendInvoice(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate(['channel' => ['nullable', Rule::enum(Channel::class)]]);
        $this->invoices->send($invoice->load(['customer', 'lead', 'trip.lead']), isset($data['channel']) ? Channel::from($data['channel']) : null, $request->user());

        return $this->done("The payment link for {$invoice->number} is on its way.");
    }

    public function remind(Request $request, Invoice $invoice): RedirectResponse
    {
        if ($invoice->status === InvoiceStatus::Draft) {
            throw new UserFacing('Send the invoice first. Then you can remind them.');
        }
        $this->invoices->remind($invoice->load(['lead', 'trip.lead']), $request->user());

        return $this->done('The reminder is on its way.');
    }

    /** Money that came in outside the payment link. */
    public function record(Request $request, Invoice $invoice, Cashier $cashier): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'], 'method' => ['required', Rule::in(array_keys(Cashier::METHODS))], 'reference' => ['nullable', 'string', 'max:120'], 'note' => ['nullable', 'string', 'max:250'],
            'paid_on' => ['nullable', 'date', 'before_or_equal:'.agency()->today()->toDateString()],
        ], ['paid_on.before_or_equal' => 'The payment date is in the future.']);
        $day = isset($data['paid_on']) ? CarbonImmutable::parse($data['paid_on'], agency()->timezone) : agency()->today();
        // Today keeps the exact time, an older day is written down as noon.
        $payment = $cashier->record($invoice, (float) $data['amount'], $data['method'], ['reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null, 'paid_at' => $day->isSameDay(agency()->now()) ? now() : $day->setTime(12, 0)->utc()], $request->user());
        Activity::log('payment.recorded', agency()->money($payment->amount, $payment->currency)." was recorded by hand on {$invoice->number}.", $invoice);

        return $this->done(agency()->money($payment->amount, $payment->currency).' recorded.');
    }

    public function cancelInvoice(Invoice $invoice): RedirectResponse
    {
        if ($invoice->payments()->exists()) {
            throw new UserFacing('Money already came in on this invoice. Add a refund to the ledger instead.');
        }
        $this->invoices->cancel($invoice);
        Activity::log('invoice.cancelled', "Invoice {$invoice->number} was cancelled.", $invoice);

        return $this->done("Invoice {$invoice->number} is cancelled.");
    }

    /** Put TCS on the open invoices of a trip, or take it off again. */
    public function tcs(Request $request, Trip $trip, TcsDesk $tcs): RedirectResponse
    {
        $data = $request->validate(['collect' => ['required', 'boolean'], 'note' => ['nullable', 'required_if_declined:collect', 'string', 'max:200']], ['note.required_if_declined' => 'Write why, so your accountant can follow it.']);
        $changed = $tcs->collect($trip, $request->boolean('collect'), $data['note'] ?? null);

        return $this->done(($request->boolean('collect') ? 'TCS is on this trip now.' : 'TCS is off for this trip.').$this->newAmounts($changed));
    }

    public function pan(Request $request, Trip $trip, TcsDesk $tcs): RedirectResponse
    {
        $request->merge(['pan' => Pan::clean($request->input('pan'))]);
        $data = $request->validate(['pan' => ['required', 'regex:'.Pan::PATTERN]], ['pan.required' => 'Type the PAN.', 'pan.regex' => Pan::MESSAGE]);
        $changed = $tcs->rememberPan($trip->customer, $data['pan']);
        Activity::log('customer.pan', "The PAN of {$trip->customer->name} was added.", $trip->customer);

        return $this->done('The PAN is saved.'.$this->newAmounts($changed));
    }

    private function newAmounts(int $changed): string
    {
        return match ($changed) {
            0 => '',
            1 => ' One open invoice has a new amount. Send it again if it is already out.',
            default => " {$changed} open invoices have new amounts. Send them again if they are already out.",
        };
    }

    /** Issue a voucher, proforma or tax invoice. "again" replaces the one that is out. */
    public function issue(Request $request, Trip $trip): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(array_keys(Papers::KINDS))], 'again' => ['boolean']]);
        $current = $trip->papers()->where('kind', $data['kind'])->whereNull('voided_at')->latest('id')->first();
        $paper = $current && ($data['again'] ?? false) ? $this->papers->reissue($current, $request->user()) : $this->papers->issue($trip, $data['kind'], $request->user());

        return $this->done(Papers::KINDS[$paper->kind]." {$paper->number} is ready.");
    }

    public function sendPapers(Request $request, Trip $trip, TravelPack $pack): RedirectResponse
    {
        return app(BookingController::class)->send($request, $trip, $pack);
    }

    public function paper(Paper $paper): FileResponse
    {
        return Download::pdf($this->papers->pdf($paper), $this->papers->fileName($paper));
    }

    /** Proof of what the traveller agreed to before they paid. */
    public function agreement(PaymentAgreement $agreement): FileResponse
    {
        return Download::pdf($this->papers->agreementPdf($agreement->load(['invoice', 'termsVersion'])), "agreement-{$agreement->invoice->number}.pdf");
    }

    public function statement(Trip $trip): FileResponse
    {
        return Download::pdf($this->papers->statementPdf($trip), "statement-{$trip->ref}.pdf");
    }

    /** A line that the system never saw: a refund, a fee, a goodwill discount. */
    public function storeEntry(Request $request, Trip $trip): RedirectResponse
    {
        $data = $request->validate(['tag' => ['required', Rule::in(array_keys(Ledger::TAGS))], 'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'], 'note' => ['required', 'string', 'max:200'], 'entered_on' => ['required', 'date', 'before_or_equal:'.agency()->today()->toDateString()]],
            ['note.required' => 'Write what happened.', 'entered_on.before_or_equal' => 'The date is in the future.']);
        $entry = $trip->ledgerEntries()->create($data + ['direction' => Ledger::TAGS[$data['tag']]['direction'], 'created_by' => $request->user()->id]);
        Activity::log('ledger.added', Ledger::TAGS[$entry->tag]['label'].' of '.agency()->money($entry->amount, $trip->currency)." was added by hand: {$entry->note}", $trip);

        return $this->done($entry->tag === 'refund' ? 'Refund added. The trip is now under Refunds.' : 'Added to the ledger.');
    }

    public function destroyEntry(Trip $trip, LedgerEntry $entry): RedirectResponse
    {
        abort_unless($entry->trip_id === $trip->id, 404);
        Activity::log('ledger.removed', Ledger::TAGS[$entry->tag]['label'].' of '.agency()->money($entry->amount, $trip->currency)." was removed: {$entry->note}", $trip);
        $entry->delete();

        return $this->done('Removed.');
    }

    /** Cost and price, for the whole trip or for each thing on it. */
    public function profit(Request $request, Trip $trip): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(['package', 'items'])], 'package_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999'], 'package_sell' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'items' => ['array'], 'items.*.id' => ['required', 'integer'], 'items.*.cost' => ['required', 'numeric', 'min:0', 'max:999999999'], 'items.*.sell' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $trip->update(['profit_mode' => $data['mode']] + ($data['mode'] === 'package' ? ['package_cost' => $data['package_cost'] ?? null, 'package_sell' => $data['package_sell'] ?? null] : []));
        foreach ($data['items'] ?? [] as $row) {
            $trip->items()->whereKey($row['id'])->update(['cost' => $row['cost'], 'sell' => $row['sell']]);
        }

        return $this->done('Saved.');
    }

    public function storeLine(Request $request, Trip $trip): RedirectResponse
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:160'], 'cost' => ['required', 'numeric', 'min:0', 'max:999999999'], 'sell' => ['required', 'numeric', 'min:0', 'max:999999999']], ['label.required' => 'Name this line.']);
        $trip->profitLines()->create($data + ['sort' => (int) $trip->profitLines()->max('sort') + 1]);
        // Single lines only count when the trip is priced item by item.
        $trip->update(['profit_mode' => 'items']);

        return $this->done('Added.');
    }

    public function destroyLine(Trip $trip, ProfitLine $line): RedirectResponse
    {
        abort_unless($line->trip_id === $trip->id, 404);
        $line->delete();

        return $this->done('Removed.');
    }

    /** How vouchers and invoices look. Papers that are already out keep their old look. */
    public function style(Request $request): RedirectResponse
    {
        agency()->putSettings(['paper' => $this->look($request)]);
        Activity::log('papers.style', 'The look of vouchers and invoices was changed.');

        return $this->done('Saved. New papers use this look.');
    }

    public function preview(Request $request): FileResponse
    {
        $paper = Paper::query()->where('kind', $request->query('kind', 'voucher'))->latest('id')->first() ?? Paper::query()->latest('id')->first();
        if ($paper === null) {
            throw new UserFacing('There is no paper to show yet. Confirm a booking first.');
        }
        $paper->snapshot = ['look' => $this->look($request)] + $paper->snapshot;

        return Download::pdf($this->papers->pdf($paper), 'preview.pdf');
    }

    private function look(Request $request): array
    {
        $data = $request->validate([
            'look' => ['required', Rule::in(array_keys(Papers::LOOKS))], 'accent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'show_logo' => ['required', 'boolean'], 'signature' => ['nullable', 'string', 'max:80'], 'footer' => ['nullable', 'string', 'max:160'],
        ]);

        return ['show_logo' => $request->boolean('show_logo'), 'signature' => (string) ($data['signature'] ?? ''), 'footer' => (string) ($data['footer'] ?? '')] + $data;
    }

    private function invoice(Invoice $invoice): array
    {
        return Present::invoice($invoice) + ['remaining' => max(0, Money::subtract($invoice->amount, $invoice->payments->sum('amount')))];
    }
}
