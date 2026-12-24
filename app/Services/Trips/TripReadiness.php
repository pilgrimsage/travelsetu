<?php

namespace App\Services\Trips;

use App\Enums\DocumentType;
use App\Models\Traveller;
use App\Models\TravellerDocument;
use App\Models\Trip;
use App\Models\TripItem;

/**
 * Works out how ready a trip is to leave: what each traveller still owes, what
 * would stop them at the airport, and how much of the travel pack is done.
 *
 * A "stop" blocks the pack from being sent. A "warn" does not.
 */
class TripReadiness
{
    private const OWN_PAPERS = ['itinerary' => 'Final itinerary', 'emergency' => 'Emergency contacts', 'terms' => 'Terms and cancellation'];

    /** Relations this class reads. Load them before calling it for a list. */
    public const WITH = ['items.files', 'travellers.documents', 'invoices.payments', 'invoices.agreements', 'papers', 'itineraryVersion'];

    /** @return array{needs: array, checks: array, papers: array, received: int, total: int, percent: int, state: string} */
    public function for(Trip $trip): array
    {
        $trip->loadMissing(self::WITH);

        $needs = $this->needs($trip);
        $checks = $this->checks($trip);
        $papers = ['trip' => $this->tripPapers($trip), 'money' => $this->moneyPapers($trip), 'own' => $this->ownPapers($trip)];

        $required = array_filter($needs, fn (array $need) => $need['required']);
        $received = array_sum(array_column($required, 'have'));
        $total = array_sum(array_column($required, 'total'));
        $parts = [...$papers['trip'], ...$papers['money'], ...$papers['own']];
        $done = $received + count(array_filter($parts, fn (array $part) => $part['ok']));
        $all = $total + count($parts);
        $percent = $all > 0 ? (int) floor($done / $all * 100) : 0;

        return compact('needs', 'checks', 'papers', 'received', 'total', 'percent') + ['state' => match (true) {
            $trip->pack_sent_at !== null => 'delivered',
            $this->hasStop($checks) => 'blocked',
            $percent === 100 => 'ready',
            default => 'building',
        }];
    }

    /** Each paper this trip asks for and who has not handed it in. */
    public function needs(Trip $trip): array
    {
        $rules = $trip->document_rules + ['required' => [], 'optional' => []];
        $manual = $trip->checklist['manual'] ?? [];
        $travellers = $trip->travellers;

        return collect($rules['required'])->map(fn ($type) => [$type, true])
            ->merge(collect($rules['optional'])->map(fn ($type) => [$type, false]))
            ->map(function (array $row) use ($travellers, $manual) {
                [$type, $required] = $row;
                $byHand = isset($manual[$type]);
                $owing = $byHand ? collect() : $travellers->reject(fn (Traveller $t) => (bool) $this->document($t, $type)?->isInHand());

                return [
                    'type' => $type, 'label' => DocumentType::from($type)->label(), 'required' => $required, 'by_hand' => $byHand,
                    'total' => $travellers->count(), 'have' => $travellers->count() - $owing->count(),
                    'done' => $travellers->isNotEmpty() && $owing->isEmpty(), 'owing' => $owing->pluck('name')->values()->all(),
                ];
            })->values()->all();
    }

    /** @return array<int, array{level: string, title: string, detail: string, traveller_id: ?int, type: ?string}> */
    public function checks(Trip $trip): array
    {
        $rules = config('travelsetu.documents');
        $manual = $trip->checklist['manual'] ?? [];
        $daysLeft = (int) agency()->today()->diffInDays($trip->starts_on, false);
        $isOver = $trip->ends_on->isBefore(agency()->today());
        $found = [];
        $add = function (string $level, string $title, string $detail, ?Traveller $traveller = null, ?string $type = null) use (&$found) {
            $found[] = ['level' => $level, 'title' => $title, 'detail' => $detail, 'traveller_id' => $traveller?->id, 'type' => $type];
        };

        if ($isOver) {
            return [];
        }

        foreach ($trip->travellers as $traveller) {
            $passport = $this->document($traveller, 'passport');
            $nameOnId = $passport?->name_on_document ?: $traveller->name;
            if ($traveller->ticket_name && ! $this->sameName($traveller->ticket_name, $nameOnId)) {
                $add('stop', 'Name does not match', "{$traveller->name}: the ticket says \"{$traveller->ticket_name}\", the ID says \"{$nameOnId}\". The airline can refuse boarding.", $traveller, 'passport');
            }
            if ($passport?->expires_on && $trip->starts_on->diffInDays($passport->expires_on, false) < $rules['passport_validity_days']) {
                $add('stop', 'Passport expires too soon', "{$traveller->name}'s passport ends on {$passport->expires_on->format('j M Y')}. Most countries want six months after the trip starts.", $traveller, 'passport');
            }
            $asksVisa = in_array('visa', $trip->document_rules['required'] ?? [], true) && ! isset($manual['visa']);
            $visa = $this->document($traveller, 'visa');
            if ($asksVisa && ! $visa?->isInHand()) {
                $what = $visa?->status === 'in_process' ? 'is still in process' : 'has not been received';
                $add($daysLeft < $rules['visa_stop_days'] ? 'stop' : 'warn', 'Visa not issued', "{$traveller->name}'s visa {$what}, {$daysLeft} days before departure.", $traveller, 'visa');
            }

            $missing = collect($trip->document_rules['required'] ?? [])
                ->reject(fn ($type) => $type === 'visa' || isset($manual[$type]) || $this->document($traveller, $type)?->isInHand())
                ->map(fn ($type) => DocumentType::from($type)->label());
            if ($missing->isNotEmpty()) {
                $add('warn', 'Documents missing', "{$traveller->name} still owes ".$missing->implode(', ').'.', $traveller);
            }
            foreach ($traveller->documents->where('status', 'rejected') as $document) {
                $add('warn', 'Document rejected', "{$traveller->name}'s {$document->type->label()} was rejected".($document->note ? ": {$document->note}" : '').'.', $traveller, $document->type->value);
            }
        }

        if ($trip->travellers->count() < $trip->people()) {
            $add('warn', 'A traveller is missing', "The trip is for {$trip->people()} people, but only {$trip->travellers->count()} are listed.");
        }
        foreach ($trip->items as $item) {
            if ($item->isConfirmed() && blank($item->reference)) {
                $add('warn', 'No booking reference', "{$item->name} is marked as booked without a reference.");
            }
        }

        return $found;
    }

    public function hasStop(array $checks): bool
    {
        return in_array('stop', array_column($checks, 'level'), true);
    }

    public function documentsVerified(Trip $trip): bool
    {
        $trip->loadMissing(self::WITH);
        $required = array_filter($this->needs($trip), fn (array $need) => $need['required']);

        return $trip->travellers->isNotEmpty() && ! in_array(false, array_column($required, 'done'), true) && ! $this->hasStop($this->checks($trip));
    }

    public function suppliersConfirmed(Trip $trip): bool
    {
        $items = $trip->loadMissing('items')->items->where('status', '<>', 'cancelled');

        return $items->isNotEmpty() && $items->every(fn (TripItem $item) => $item->isConfirmed());
    }

    /** Names of travellers and the papers they still owe, for a message. */
    public function missingList(Trip $trip): array
    {
        $trip->loadMissing(self::WITH);
        $lines = [];
        foreach ($this->needs($trip) as $need) {
            if ($need['required'] && $need['owing'] !== []) {
                $lines[] = $need['label'].' for '.implode(', ', $need['owing']);
            }
        }

        return $lines;
    }

    private function tripPapers(Trip $trip): array
    {
        return $trip->items->where('status', '<>', 'cancelled')->map(fn (TripItem $item) => [
            'key' => "item-{$item->id}", 'label' => $item->kind->label().', '.$item->name,
            'ok' => $item->isConfirmed(),
            'why' => match (true) {
                ! $item->isConfirmed() => 'Not booked yet',
                $item->files->isEmpty() => 'Booked, no file uploaded',
                default => $item->files->first()->name,
            },
        ])->values()->all();
    }

    private function moneyPapers(Trip $trip): array
    {
        return $trip->invoices->reject(fn ($invoice) => $invoice->status->value === 'cancelled')->map(fn ($invoice) => [
            'key' => "invoice-{$invoice->id}", 'label' => ucfirst($invoice->kind).' payment, '.$invoice->number, 'ok' => $invoice->isPaid(),
            'why' => $invoice->isPaid() ? 'Paid' : ($invoice->due_on ? 'Due '.$invoice->due_on->format('j M Y') : 'Not paid'),
        ])->values()->all();
    }

    private function ownPapers(Trip $trip): array
    {
        $ticked = $trip->checklist['own'] ?? [];
        $agreed = $trip->invoices->contains(fn ($invoice) => $invoice->agreements->isNotEmpty());
        $facts = [
            'itinerary' => [$trip->itinerary_signed_at !== null || $trip->itineraryVersion?->approved_at !== null, 'Approved by the traveller', 'Not approved yet'],
            'emergency' => [$trip->emergency_contacts !== [], 'Added', 'Add at least one contact'],
            'terms' => [$agreed, 'Agreed with the payment', 'Not agreed yet'],
        ];

        return collect(self::OWN_PAPERS)->map(fn (string $label, string $key) => [
            'key' => $key, 'label' => $label, 'ok' => $facts[$key][0] || isset($ticked[$key]), 'by_hand' => isset($ticked[$key]),
            'why' => $facts[$key][0] ? $facts[$key][1] : (isset($ticked[$key]) ? 'Marked done by hand' : $facts[$key][2]),
        ])->values()->all();
    }

    private function document(Traveller $traveller, string $type): ?TravellerDocument
    {
        return $traveller->documents->first(fn (TravellerDocument $document) => $document->type->value === $type);
    }

    /** Airlines compare letters, not spacing, case or titles. */
    private function sameName(string $a, string $b): bool
    {
        $clean = fn (string $name) => preg_replace('/[^\p{L}]/u', '', preg_replace('/^(mr|mrs|ms|miss|mstr|master|dr)\.?\s+/iu', '', trim(mb_strtolower($name))));

        return $clean($a) === $clean($b);
    }
}
