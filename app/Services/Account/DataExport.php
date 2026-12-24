<?php

namespace App\Services\Account;

use App\Exports\SheetExport;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Review;
use App\Models\Traveller;
use App\Models\Trip;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use ZipArchive;

/**
 * Everything an agency may want to take along, as sheets in one zip file. Rows
 * are read and written in small groups, so a big agency needs no more memory
 * than a small one. Numbers of passports and IDs are left out.
 */
class DataExport
{
    /** @return string the path of a temporary zip file */
    public function make(): string
    {
        $path = $this->temporaryFile();
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $parts = [];
        foreach ($this->sheets() as $name => [$query, $columns]) {
            $parts[] = $part = $this->temporaryFile();
            $this->write($part, $query, $columns);
            $zip->addFile($part, "{$name}.csv");
        }
        $zip->close();
        array_map(unlink(...), $parts);

        return $path;
    }

    /** @return array<string, array{0: Builder, 1: array<string, Closure>}> */
    private function sheets(): array
    {
        return [
            'leads' => [Lead::query()->with('assignee'), [
                'Reference' => fn ($l) => $l->ref, 'Name' => fn ($l) => $l->name, 'Phone' => fn ($l) => $l->phone, 'Email' => fn ($l) => $l->email, 'Status' => fn ($l) => $l->status->label(),
                'Channel' => fn ($l) => $l->channel->label(), 'Source' => fn ($l) => $l->source, 'Destination' => fn ($l) => $l->destination, 'Travel date' => fn ($l) => $this->day($l->travel_date), 'Nights' => fn ($l) => $l->nights,
                'Adults' => fn ($l) => $l->adults, 'Children' => fn ($l) => $l->children, 'Trip type' => fn ($l) => $l->trip_type, 'Hotel' => fn ($l) => $l->hotel_category, 'Budget per person' => fn ($l) => $l->budget_per_person,
                'Quoted' => fn ($l) => $l->quoted_amount, 'Booked' => fn ($l) => $l->booked_amount, 'Lost because' => fn ($l) => $l->lost_reason, 'Owner' => fn ($l) => $l->assignee?->name, 'Requests' => fn ($l) => $l->requests, 'Notes' => fn ($l) => $l->notes, 'Received' => fn ($l) => $this->moment($l->created_at),
            ]],
            'customers' => [Customer::query(), [
                'Name' => fn ($c) => $c->name, 'Phone' => fn ($c) => $c->phone, 'Email' => fn ($c) => $c->email, 'Company' => fn ($c) => $c->company, 'GSTIN' => fn ($c) => $c->gstin, 'Address' => fn ($c) => $c->address, 'City' => fn ($c) => $c->city, 'State' => fn ($c) => $c->state,
                'Birthday' => fn ($c) => $this->day($c->born_on), 'Anniversary' => fn ($c) => $this->day($c->married_on), 'May get offers' => fn ($c) => $c->marketing_paused_at ? 'No' : 'Yes', 'Notes' => fn ($c) => $c->notes,
            ]],
            'trips' => [Trip::query()->with(['customer', 'owner']), [
                'Reference' => fn ($t) => $t->ref, 'Trip' => fn ($t) => $t->title, 'Customer' => fn ($t) => $t->customer?->name, 'Destination' => fn ($t) => $t->destination, 'Starts' => fn ($t) => $this->day($t->starts_on), 'Ends' => fn ($t) => $this->day($t->ends_on),
                'Adults' => fn ($t) => $t->adults, 'Children' => fn ($t) => $t->children, 'Total' => fn ($t) => $t->total, 'Currency' => fn ($t) => $t->currency, 'Status' => fn ($t) => $t->status->label(), 'Owner' => fn ($t) => $t->owner?->name,
            ]],
            'travellers' => [Traveller::query()->with('trip'), [
                'Trip' => fn ($t) => $t->trip?->ref, 'Name' => fn ($t) => $t->name, 'Relation' => fn ($t) => $t->relation, 'Birthday' => fn ($t) => $this->day($t->born_on),
            ]],
            'invoices' => [Invoice::query()->with(['customer', 'trip']), [
                'Invoice' => fn ($i) => $i->number, 'Title' => fn ($i) => $i->title, 'Customer' => fn ($i) => $i->customer?->name, 'Trip' => fn ($i) => $i->trip?->ref, 'Amount' => fn ($i) => $i->amount, 'TCS in it' => fn ($i) => $i->tcs, 'Currency' => fn ($i) => $i->currency,
                'Status' => fn ($i) => ucfirst($i->displayStatus()), 'Due' => fn ($i) => $this->day($i->due_on), 'Paid' => fn ($i) => $this->moment($i->paid_at),
            ]],
            'payments' => [Payment::query()->with(['invoice', 'customer']), [
                'Received' => fn ($p) => $this->moment($p->paid_at), 'Invoice' => fn ($p) => $p->invoice?->number, 'Customer' => fn ($p) => $p->customer?->name, 'Amount' => fn ($p) => $p->amount, 'TCS in it' => fn ($p) => $p->tcs, 'Currency' => fn ($p) => $p->currency,
                'Method' => fn ($p) => $p->method, 'Reference' => fn ($p) => $p->reference ?? $p->gateway_payment_id,
            ]],
            'messages' => [Message::query()->with('conversation')->where('status', '<>', 'draft'), [
                'When' => fn ($m) => $this->moment($m->sent_at ?? $m->created_at), 'With' => fn ($m) => $m->conversation?->contact_name, 'Channel' => fn ($m) => $m->conversation?->channel->label(), 'Direction' => fn ($m) => $m->direction === 'in' ? 'From them' : 'From us', 'Written by' => fn ($m) => $m->author, 'Text' => fn ($m) => $m->body,
            ]],
            'reviews' => [Review::query()->submitted()->with(['customer', 'trip']), [
                'When' => fn ($r) => $this->moment($r->submitted_at), 'Customer' => fn ($r) => $r->customer?->name, 'Trip' => fn ($r) => $r->trip?->ref, 'Stars' => fn ($r) => $r->rating, 'Text' => fn ($r) => $r->body, 'Reply' => fn ($r) => $r->reply_status === 'approved' ? $r->reply : null,
            ]],
        ];
    }

    /** @param array<string, Closure> $columns */
    private function write(string $path, Builder $query, array $columns): void
    {
        $file = fopen($path, 'w');
        // Excel needs this mark to read names in other scripts correctly.
        fwrite($file, "\xEF\xBB\xBF");
        fputcsv($file, array_keys($columns), escape: '');
        foreach ($query->lazyById(500) as $record) {
            fputcsv($file, array_map(fn (Closure $read) => SheetExport::safe($read($record)), array_values($columns)), escape: '');
        }
        fclose($file);
    }

    private function day(?CarbonInterface $day): ?string
    {
        return $day?->toDateString();
    }

    private function moment(?CarbonInterface $moment): ?string
    {
        return $moment?->setTimezone(agency()->timezone)->format('Y-m-d H:i');
    }

    private function temporaryFile(): string
    {
        return tempnam(sys_get_temp_dir(), 'export');
    }
}
