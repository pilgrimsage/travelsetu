<?php

namespace Database\Seeders\Demo;

use App\Enums\TripStatus;
use App\Models\Trip;
use App\Models\TripItem;
use App\Models\User;
use App\Services\Itineraries\ItineraryBuilder;
use App\Services\Payments\Bookings;
use App\Services\Payments\Cashier;
use App\Services\Trips\TripDesk;

/**
 * Bookings, supplier items, payments and traveller papers.
 */
class TripPart
{
    /** Who to write to, by supplier name. */
    private const SUPPLIER_DOMAIN = 'suppliers.example';

    public function __construct(
        private readonly Bookings $bookings,
        private readonly Cashier $cashier,
        private readonly TripDesk $desk,
        private readonly ItineraryBuilder $builder,
    ) {}

    public function run(DemoData $data, User $owner): void
    {
        foreach ($data->rows['trips'] as $row) {
            $trip = $this->book($data, $row);
            $data->trips[$row['lead']] = $trip;
            $this->items($data, $trip, $row);
        }
        foreach ($data->rows['documents'] as $row) {
            isset($data->trips[$row['lead']]) && $this->papers($data, $row, $owner);
        }

        $this->finish($data, $owner);
    }

    private function book(DemoData $data, array $row): Trip
    {
        $lead = $data->leads[$row['lead']]->refresh();
        $agent = $lead->assignee;
        [$day, $time] = $row['confirmed'];
        $confirmed = $data->at($day, $time);

        $version = $lead->itineraries()->latest('id')->first()?->versions()->orderByDesc('number')->first();
        if ($version) {
            $data->travel($confirmed->subMinutes(20), fn () => $this->builder->approve($version->setRelation('itinerary', $version->itinerary->setRelation('lead', $lead)), $lead->name));
            $lead->refresh();
        }

        // A won lead was made in its final state so the list is right even without trips.
        $trip = $data->travel($confirmed, fn () => $this->bookings->confirm($lead, [
            'title' => $row['title'], 'starts_on' => $data->date($row['starts'])->toDateString(), 'nights' => $lead->nights,
            'adults' => $lead->adults, 'children' => $lead->children, 'total' => $row['total'], 'advance' => $row['advance'],
            'balance_due_on' => $data->date($row['balance_due'] ?? $row['starts'] - 15)->toDateString(),
        ], $agent));

        $trip->update(['wants' => array_filter($row['wants'] ?? []) + $trip->wants, 'requests' => $row['requests'] ?? $trip->requests]);
        [$advance, $balance] = [$trip->invoices[0] ?? $trip->invoices()->first(), $trip->invoices()->skip(1)->first()];

        foreach ([[$advance, $row['advance_paid'] ?? null, 'upi'], [$balance, $row['balance_paid'] ?? null, 'bank_transfer']] as [$invoice, $paid, $method]) {
            if ($invoice && $paid) {
                $at = $data->at(...$paid);
                $data->travel($at, fn () => $this->cashier->record($invoice->refresh(), $invoice->amount, $method, ['reference' => 'DEMO'.str_pad((string) $invoice->id, 6, '0', STR_PAD_LEFT)], $agent));
            }
        }

        return $trip->refresh();
    }

    private function items(DemoData $data, Trip $trip, array $row): void
    {
        if ($row['items'] === []) {
            return;
        }
        $trip->items()->delete();
        $share = $row['total'] / max(1, array_sum(array_column($row['items'], 'cost')));
        [$day] = $row['confirmed'];

        foreach ($row['items'] as $i => $line) {
            $vendor = $line['vendor'] ?? null;
            $item = $data->travel($data->at(min(0, $day + 2 + $i), '13:10'), fn () => $this->desk->saveItem($trip->refresh(), array_filter([
                'kind' => $line['kind'], 'name' => $line['name'], 'vendor' => $vendor, 'reference' => $line['reference'] ?? null, 'cost' => $line['cost'],
                'sell' => round($line['cost'] * $share, 2), 'status' => $line['status'], 'note' => $data->fill($line['note'] ?? null), 'details' => $data->fill($line['details'] ?? []),
                'vendor_email' => in_array($line['kind'], ['hotel', 'transport', 'guide', 'activity'], true) ? $this->supplierEmail($vendor ?? $line['name']) : null,
            ], fn ($v) => $v !== null)));

            foreach ($line['tickets'] ?? [] as $name) {
                $this->file($trip, $item, $name, $line);
            }
        }
        $trip->files()->create(['category' => 'supplier', 'name' => 'supplier-rates.png', 'for_traveller' => false, 'uploaded_by' => $trip->owner_id] + SampleFile::save("trips/{$trip->id}", 'Supplier rates', $trip->title));
    }

    private function file(Trip $trip, TripItem $item, string $name, array $line): void
    {
        $category = match ($line['kind']) {
            'hotel' => 'hotel', 'permit' => 'permit', default => 'ticket'
        };
        $trip->files()->create(['trip_item_id' => $item->id, 'category' => $category, 'name' => preg_replace('/\.\w+$/', '.png', $name), 'for_traveller' => true, 'uploaded_by' => $trip->owner_id]
            + SampleFile::save("trips/{$trip->id}", $line['name'], $trip->customer->name));
    }

    private function supplierEmail(string $name): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-').'@'.self::SUPPLIER_DOMAIN;
    }

    private function papers(DemoData $data, array $row, User $owner): void
    {
        $trip = $data->trips[$row['lead']];
        $trip->update(['group_type' => $row['group'], 'emergency_contacts' => $row['contacts'] ? [
            ['name' => 'DASU operations desk', 'phone' => '+91 55500 20001', 'role' => 'Our team, any time'],
            ['name' => 'Local partner', 'phone' => '+91 55500 30010', 'role' => 'On the ground'],
        ] : []]);

        foreach ($row['travellers'] as $i => $person) {
            $traveller = $trip->travellers()->updateOrCreate(
                $i === 0 ? ['is_lead' => true] : ['name' => $person['name']],
                ['name' => $person['name'], 'ticket_name' => $person['ticket_name'] ?? null, 'relation' => $person['relation'], 'sort' => $i],
            );
            foreach ($person['documents'] ?? [] as $paper) {
                $hasFile = isset($paper['file']);
                $isChecked = $paper['status'] === 'verified';
                $traveller->documents()->create([
                    'trip_id' => $trip->id, 'type' => $paper['type'], 'status' => $paper['status'], 'name_on_document' => $person['name'],
                    'number' => isset($paper['last4']) ? 'Z0000'.$paper['last4'] : null, 'expires_on' => $data->fill($paper['expires'] ?? null),
                    'verified_by' => $isChecked ? $owner->id : null, 'verified_at' => $isChecked ? now()->subDays(3) : null,
                    'file_name' => $hasFile ? preg_replace('/\.\w+$/', '.png', $paper['file']) : null, 'from_traveller' => $hasFile && $i === 0,
                ] + ($hasFile ? SampleFile::save("travellers/{$traveller->id}", $paper['type'], $person['name']) : []));
            }
        }
    }

    /** Trips whose dates have come are moved along, and a few details that need people. */
    private function finish(DemoData $data, User $owner): void
    {
        foreach ([2, 13, 14, 15, 19] as $lead) {
            $trip = $data->trips[$lead];
            $trip->update(['itinerary_signed_at' => $trip->created_at->addDays(3), 'itinerary_signed_name' => $trip->customer->name]);
        }
        foreach ([13 => -1, 14 => -21, 15 => -7] as $lead => $day) {
            $trip = $data->trips[$lead];
            $trip->update(['pack_approved_at' => $data->at($day, '15:30'), 'pack_approved_by' => $owner->id, 'pack_sent_at' => $lead === 13 ? null : $data->at($day, '15:45')]);
        }

        // A delay on the airport pickup, paid back after the trip.
        $dubai = $data->trips[14];
        $dubai->ledgerEntries()->create(['tag' => 'refund', 'direction' => 'credit', 'amount' => 2000, 'note' => 'Airport pickup was 20 minutes late', 'entered_on' => $data->date(-8), 'created_by' => $owner->id]);

        $this->desk->moveByDate();
        $dubai->refresh()->status === TripStatus::Completed && $dubai->update(['completed_at' => $data->at(-13, '09:00')]);
        $data->leads[14]->refresh()->update(['needs_human' => false]);
    }
}
