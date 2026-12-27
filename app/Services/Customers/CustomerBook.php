<?php

namespace App\Services\Customers;

use App\Enums\TripStatus;
use App\Models\Customer;
use App\Models\Trip;
use App\Support\Sql;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Customers with their trips and spending worked out by the database, and the
 * segments built on those numbers. Customers, After-sales and Feedback all use
 * this, so a segment means the same thing everywhere.
 */
class CustomerBook
{
    /** Days ahead a birthday or anniversary counts as coming up. */
    public const OCCASION_DAYS = 60;

    public const SEGMENTS = [
        'honeymoon' => ['name' => 'Honeymooners', 'why' => 'Anniversary offers work best here', 'icon' => 'heart', 'tone' => 'coral'],
        'family' => ['name' => 'Families', 'why' => 'School holidays drive their dates', 'icon' => 'users', 'tone' => 'blue'],
        'group' => ['name' => 'Groups and corporate', 'why' => 'One contact, many seats', 'icon' => 'briefcase', 'tone' => 'purple'],
        'high' => ['name' => 'High spenders', 'why' => 'Never discount, always upgrade', 'icon' => 'diamond', 'tone' => 'amber'],
        'lapsed' => ['name' => 'Quiet for a year', 'why' => 'Cheaper to win back than to buy a new lead', 'icon' => 'clock', 'tone' => 'red'],
        'referrers' => ['name' => 'Referrers', 'why' => 'They already sell for you', 'icon' => 'share', 'tone' => 'green'],
    ];

    /** Groups on the After-sales page. Only people who are back home. */
    public const AFTERSALES = [
        'just_back' => ['name' => 'Just back', 'why' => 'Home in the last 7 days. Say thank you.', 'icon' => 'plane', 'tone' => 'green'],
        'review_pending' => ['name' => 'Review pending', 'why' => 'Back 8 to 30 days, no review yet', 'icon' => 'star', 'tone' => 'amber'],
        'occasions' => ['name' => 'Birthday or anniversary soon', 'why' => 'In the next 60 days', 'icon' => 'cake', 'tone' => 'coral'],
        'referrers' => ['name' => 'Referrers', 'why' => 'They already send you people', 'icon' => 'share', 'tone' => 'purple'],
        'high' => ['name' => 'High spenders', 'why' => 'Never discount, always upgrade', 'icon' => 'diamond', 'tone' => 'amber'],
        'repeat' => ['name' => 'Booked again', 'why' => 'Two trips or more. Offer them the next season first', 'icon' => 'repeat', 'tone' => 'green'],
        'five_stars' => ['name' => 'Gave five stars', 'why' => 'Ask them to bring a friend', 'icon' => 'star', 'tone' => 'amber'],
        'honeymoon' => ['name' => 'Honeymooners', 'why' => 'An anniversary or a first family trip comes next', 'icon' => 'heart', 'tone' => 'coral'],
        'quiet_12' => ['name' => 'Quiet for 12 to 18 months', 'why' => 'First win-back message', 'icon' => 'clock', 'tone' => 'coral'],
        'quiet_18' => ['name' => 'Quiet for over 18 months', 'why' => 'Second message, stronger offer', 'icon' => 'clock', 'tone' => 'red'],
    ];

    /**
     * Customers who have at least one booked trip, with these extra columns:
     * trips_count, spent, last_back_on, last_destination, next_trip_on,
     * group_types, referrals_count, has_open_trip, reviewed_last.
     */
    public function query(): Builder
    {
        return $this->everyone()->where('trips_count', '>', 0);
    }

    /** The same columns for every customer, also those who never booked. */
    public function everyone(): Builder
    {
        $booked = "'".implode("','", TripStatus::bookedValues())."'";
        $today = agency()->today()->toDateString();
        $trips = fn (string $select) => Trip::query()->withoutGlobalScopes()->selectRaw($select)
            ->whereColumn('trips.customer_id', 'customers.id')->whereNull('trips.deleted_at')->whereRaw("trips.status in ({$booked})");

        $inner = Customer::query()->select('customers.*')
            ->selectSub($trips('count(*)'), 'trips_count')
            // Money received, plus old trips that were written down by hand and never had an invoice.
            ->selectRaw("(select coalesce(sum(p.amount - p.tcs), 0) from payments p where p.customer_id = customers.id) + (select coalesce(sum(t.total), 0) from trips t where t.customer_id = customers.id and t.deleted_at is null and t.status = 'completed' and not exists (select 1 from invoices i where i.trip_id = t.id)) as spent")
            ->selectSub($trips('max(trips.ends_on)')->where('trips.ends_on', '<', $today), 'last_back_on')
            ->selectSub($trips('trips.destination')->where('trips.ends_on', '<', $today)->orderByDesc('trips.ends_on')->limit(1), 'last_destination')
            ->selectSub($trips('trips.id')->where('trips.ends_on', '<', $today)->orderByDesc('trips.ends_on')->limit(1), 'last_trip_id')
            ->selectSub($trips('min(trips.starts_on)')->where('trips.ends_on', '>=', $today), 'next_trip_on')
            ->selectSub($trips(Sql::choose('group_concat(distinct trips.group_type)', "string_agg(distinct trips.group_type, ',')")), 'group_types')
            ->selectRaw("(select count(*) from referrals r where r.customer_id = customers.id and r.status <> 'asked') as referrals_count")
            ->selectRaw('exists(select 1 from reviews v join trips t on t.id = v.trip_id where t.customer_id = customers.id and v.submitted_at is not null and t.ends_on = (select max(x.ends_on) from trips x where x.customer_id = customers.id and x.ends_on < ?)) as reviewed_last', [$today]);

        // Wrapped once, so the worked-out columns can be used in where and order by.
        return Customer::query()->fromSub($inner, 'customers')->withCasts([
            'spent' => 'float', 'last_back_on' => 'date', 'next_trip_on' => 'date', 'reviewed_last' => 'boolean',
        ]);
    }

    /** Only people who have come home from a trip. */
    public function travelled(): Builder
    {
        return $this->query()->whereNotNull('last_back_on');
    }

    public function inSegment(Builder $query, ?string $segment): Builder
    {
        $today = agency()->today();
        $high = (float) agency()->setting('leads.high_value_amount');

        return match ($segment) {
            'honeymoon' => $query->whereLike('group_types', '%honeymoon%'),
            'family' => $query->whereLike('group_types', '%family%'),
            'group' => $query->where(fn ($q) => $q->whereLike('group_types', '%group%')->orWhereLike('group_types', '%corporate%')),
            'high' => $query->where('spent', '>=', $high),
            'lapsed' => $query->where('last_back_on', '<=', $today->subMonths(12))->whereNull('next_trip_on'),
            'referrers' => $query->where('referrals_count', '>', 0),
            'repeat' => $query->where('trips_count', '>=', 2),
            'five_stars' => $query->whereExists(fn ($q) => $q->selectRaw('1')->from('reviews')->whereColumn('reviews.customer_id', 'customers.id')->where('rating', 5)),
            'just_back' => $query->where('last_back_on', '>=', $today->subDays(7)),
            'review_pending' => $query->whereBetween('last_back_on', [$today->subDays(30), $today->subDays(8)])->where('reviewed_last', false),
            'occasions' => $query->where(fn ($q) => $this->occasionWithin($q, 'born_on', 0, self::OCCASION_DAYS)->orWhere(fn ($or) => $this->occasionWithin($or, 'married_on', 0, self::OCCASION_DAYS))),
            'quiet_12' => $query->where('last_back_on', '<=', $today->subMonths(12))->where('last_back_on', '>', $today->subMonths(18))->whereNull('next_trip_on'),
            'quiet_18' => $query->where('last_back_on', '<=', $today->subMonths(18))->whereNull('next_trip_on'),
            default => $query,
        };
    }

    /** People whose birthday or anniversary falls in a window of days from today. */
    public function occasionWithin(Builder $query, string $column, int $from, int $to): Builder
    {
        $days = [];
        for ($i = $from, $day = agency()->today()->addDays($from); $i <= $to; $i++, $day = $day->addDay()) {
            $days[] = $day->format('md');
            // Born on 29 February: wish them on 28 February in other years.
            if ($day->format('md') === '0228' && ! $day->isLeapYear()) {
                $days[] = '0229';
            }
        }

        return $query->whereNotNull($column)->whereIn(DB::raw(Sql::choose("date_format({$column}, '%m%d')", "to_char({$column}, 'MMDD')")), $days);
    }

    /** How many people each segment holds, worked out in one pass. */
    public function segmentCounts(): array
    {
        $counts = array_fill_keys(array_keys(self::SEGMENTS), 0);
        foreach ($this->query()->select(['id', 'group_types', 'spent', 'last_back_on', 'next_trip_on', 'referrals_count'])->cursor() as $customer) {
            foreach ($this->segmentsOf($customer) as $segment) {
                $counts[$segment['key']]++;
            }
        }

        return $counts;
    }

    /** @return array<string, int> People back home, by after-sales group. */
    public function aftersalesCounts(): array
    {
        return array_map(fn (string $key) => $this->inSegment($this->travelled(), $key)->count(), array_combine(array_keys(self::AFTERSALES), array_keys(self::AFTERSALES)));
    }

    /** @return array<int, array{key: string, name: string, icon: string, tone: string}> */
    public function segmentsOf(Customer $customer): array
    {
        $types = mb_strtolower((string) $customer->group_types);
        $isIn = [
            'honeymoon' => str_contains($types, 'honeymoon'),
            'family' => str_contains($types, 'family'),
            'group' => str_contains($types, 'group') || str_contains($types, 'corporate'),
            'high' => $customer->spent >= (float) agency()->setting('leads.high_value_amount'),
            'lapsed' => $customer->last_back_on !== null && $customer->next_trip_on === null && $customer->last_back_on->lte(agency()->today()->subMonths(12)),
            'referrers' => $customer->referrals_count > 0,
        ];

        return array_values(array_map(
            fn (string $key) => ['key' => $key, 'name' => self::SEGMENTS[$key]['name'], 'icon' => self::SEGMENTS[$key]['icon'], 'tone' => self::SEGMENTS[$key]['tone']],
            array_keys(array_filter($isIn)),
        ));
    }

    /** The next birthday or anniversary within 60 days. */
    public function nextOccasion(Customer $customer): ?array
    {
        $today = agency()->today();
        $found = [];
        foreach (['born_on' => 'Birthday', 'married_on' => 'Anniversary'] as $column => $label) {
            if ($customer->{$column} === null) {
                continue;
            }
            $next = $customer->{$column}->toImmutable()->setYear($today->year);
            $next = $next->isBefore($today) ? $next->addYear() : $next;
            $days = (int) $today->diffInDays($next);
            if ($days <= self::OCCASION_DAYS) {
                $found[] = ['kind' => $label, 'date' => $next->toDateString(), 'days' => $days, 'years' => $next->year - $customer->{$column}->year];
            }
        }
        usort($found, fn ($a, $b) => $a['days'] <=> $b['days']);

        return $found[0] ?? null;
    }
}
