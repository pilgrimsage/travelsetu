<?php

namespace App\Services\Payments;

use App\Enums\InvoiceStatus;
use App\Http\Present;
use App\Models\Invoice;
use App\Models\Trip;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * The payment schedule: every trip in the list it belongs to, with what is
 * paid, what comes next and which papers are out.
 */
class PaymentBoard
{
    public const LISTS = ['overdue', 'awaiting_advance', 'balance_due', 'settled', 'refund'];

    /** The first line that fits wins, so a trip is in exactly one list. */
    private const LIST = <<<'SQL'
        case when trips.status = 'cancelled' or exists (select 1 from ledger_entries l where l.trip_id = trips.id and l.tag = 'refund') then 'refund'
             when exists (select 1 from invoices i where i.trip_id = trips.id and i.status = 'sent' and i.due_on < ?) then 'overdue'
             when exists (select 1 from invoices i where i.trip_id = trips.id and i.status in ('draft', 'sent') and i.kind in ('advance', 'full')) then 'awaiting_advance'
             when exists (select 1 from invoices i where i.trip_id = trips.id and i.status in ('draft', 'sent')) then 'balance_due'
             else 'settled' end
    SQL;

    private const OPEN = <<<'SQL'
        (select coalesce(sum(i.amount), 0) from invoices i where i.trip_id = trips.id and i.status in ('draft', 'sent'))
        - (select coalesce(sum(p.amount), 0) from payments p join invoices i on i.id = p.invoice_id where p.trip_id = trips.id and i.status in ('draft', 'sent'))
    SQL;

    public function __construct(private readonly Ledger $ledger) {}

    /** @return array<string, array{count: int, amount: float}> */
    public function amounts(): array
    {
        $rows = $this->base()->selectRaw('('.self::LIST.') as list, count(*) as trips, sum('.self::OPEN.') as open', [$this->today()])->groupBy('list')->toBase()->get()->keyBy('list');
        $lists = collect(self::LISTS)->mapWithKeys(fn (string $list) => [$list => ['count' => (int) ($rows[$list]->trips ?? 0), 'amount' => (float) ($rows[$list]->open ?? 0)]]);

        return ['all' => ['count' => $lists->sum('count'), 'amount' => Money::round($lists->sum('amount'))]] + $lists->all();
    }

    public function trips(?string $list, string $search): LengthAwarePaginator
    {
        return $this->base()->with(['customer', 'invoices.payments', 'payments', 'ledgerEntries', 'papers'])
            ->when($list, fn (Builder $q) => $q->whereRaw('('.self::LIST.') = ?', [$this->today(), $list]))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereLike('title', "%{$search}%")->orWhereLike('ref', "%{$search}%")->orWhereHas('customer', fn (Builder $q) => $q->whereLike('name', "%{$search}%"))))
            // What needs attention first: the nearest open due date, then the newest trips.
            ->orderByRaw("(select min(i.due_on) from invoices i where i.trip_id = trips.id and i.status in ('draft', 'sent')) is null, (select min(i.due_on) from invoices i where i.trip_id = trips.id and i.status in ('draft', 'sent')) asc")->orderByDesc('starts_on')
            ->paginate(12)->withQueryString()->through($this->row(...));
    }

    private function row(Trip $trip): array
    {
        $summary = $this->ledger->summary($trip);
        $live = $trip->invoices->where('status', '<>', InvoiceStatus::Cancelled);
        $first = $live->first(fn (Invoice $invoice) => in_array($invoice->kind, ['advance', 'full'], true));
        $next = $live->reject->isPaid()->sortBy('due_on')->first();
        $papers = $trip->papers->whereNull('voided_at')->keyBy('kind');

        return Present::trip($trip) + [
            'customer' => $trip->customer->only(['id', 'name']), 'list' => $this->ledger->bucket($trip), 'summary' => $summary,
            'first' => $first ? Present::invoice($first) : null,
            'next' => $next ? Present::invoice($next) + ['remaining' => Money::subtract($next->amount, $next->payments->sum('amount'))] : null,
            'papers' => collect(Papers::KINDS)->keys()->map(fn (string $kind) => ['label' => ['voucher' => 'Voucher', 'proforma' => 'Proforma', 'tax_invoice' => 'Tax'][$kind], 'id' => $papers->get($kind)?->id])->all(),
        ];
    }

    /** Trips that ever had an invoice. A cancelled trip stays only when money came in. */
    private function base(): Builder
    {
        return Trip::query()->whereHas('invoices')->where(fn (Builder $q) => $q->whereNot('status', 'cancelled')->orWhereHas('payments'));
    }

    private function today(): string
    {
        return agency()->today()->toDateString();
    }
}
