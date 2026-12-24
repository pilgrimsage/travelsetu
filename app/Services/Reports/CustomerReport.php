<?php

namespace App\Services\Reports;

use App\Models\Customer;
use App\Services\Customers\CustomerBook;
use App\Support\DateRange;
use Illuminate\Support\Collection;

/** The people behind the leads of a report: who booked, who came back, who spends most. */
class CustomerReport
{
    public function __construct(private readonly LeadPool $pool, private readonly CustomerBook $book) {}

    /** @param array<string, mixed> $filters */
    public function build(DateRange $range, array $filters): array
    {
        $query = $this->book->query();
        // All time without a filter is the whole book, also people who booked before TravelSetu and have no lead.
        if ($range->from || $range->to || array_filter($filters)) {
            $query->whereIn('id', $this->pool->query($range, $filters)->toBase()->select('leads.customer_id'));
        }
        /** @var Collection<int, Customer> $people */
        $people = $query->orderByDesc('spent')->orderBy('id')->get();
        $again = $people->where('trips_count', '>=', 2)->count();
        $counts = $people->flatMap(fn (Customer $customer) => array_column($this->book->segmentsOf($customer), 'key'))->countBy();

        return [
            'total' => $people->count(),
            'again' => $again,
            'again_percent' => $people->isEmpty() ? null : (int) round($again / $people->count() * 100),
            'coming' => $people->whereNotNull('next_trip_on')->count(),
            'average' => $people->isEmpty() ? null : round((float) $people->avg('spent')),
            'segments' => collect(CustomerBook::SEGMENTS)->map(fn (array $segment, string $key) => ['key' => $key, 'label' => $segment['name'], 'count' => $counts[$key] ?? 0])->sortByDesc('count')->values()->all(),
            'top' => $people->take(8)->map(fn (Customer $customer) => [
                'id' => $customer->id, 'name' => $customer->name, 'city' => $customer->city, 'trips' => $customer->trips_count, 'spent' => $customer->spent,
                'last' => $customer->last_destination, 'back_on' => $customer->last_back_on?->toDateString(), 'next_on' => $customer->next_trip_on?->toDateString(),
            ])->all(),
        ];
    }
}
