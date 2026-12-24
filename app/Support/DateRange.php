<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Http\Request;

/**
 * The period picked on a page, as whole days where the agency is.
 */
final class DateRange
{
    public const NAMES = [
        'day' => 'Day', 'week' => 'Week', 'month' => 'Month', 'all' => 'All time', 'quarter' => 'Quarter',
        'half' => '6 months', 'year' => 'Year', 'last_30' => 'Last 30 days', 'last_90' => 'Last 90 days', 'custom' => 'Range',
    ];

    private function __construct(
        public readonly string $key,
        public readonly ?CarbonImmutable $from,
        public readonly ?CarbonImmutable $to,
    ) {}

    public static function of(string $key, ?string $from = null, ?string $to = null): self
    {
        $today = agency()->today();

        return match ($key) {
            'day' => new self($key, $today, $today),
            'week' => new self($key, $today->startOfWeek(), $today->endOfWeek()->startOfDay()),
            'month' => new self($key, $today->startOfMonth(), $today->endOfMonth()->startOfDay()),
            'quarter' => new self($key, $today->startOfQuarter(), $today->endOfQuarter()->startOfDay()),
            'half' => new self($key, $today->startOfYear()->addMonths($today->month > 6 ? 6 : 0), $today->startOfYear()->addMonths($today->month > 6 ? 12 : 6)->subDay()),
            'year' => new self($key, $today->startOfYear(), $today->endOfYear()->startOfDay()),
            'last_30' => new self($key, $today->subDays(29), $today),
            'last_90' => new self($key, $today->subDays(89), $today),
            'custom' => self::custom($from, $to),
            default => new self('all', null, null),
        };
    }

    public static function fromRequest(Request $request, string $default = 'all'): self
    {
        return self::of((string) $request->query('range', $default), $request->query('from'), $request->query('to'));
    }

    /** The same number of days just before this period, or null for all time. */
    public function previous(): ?self
    {
        if ($this->from === null || $this->to === null) {
            return null;
        }
        $days = (int) $this->from->diffInDays($this->to) + 1;

        return new self('custom', $this->from->subDays($days), $this->from->subDay());
    }

    /** Filter on a date column. */
    public function onDate(Builder $query, string|Expression $column): Builder
    {
        $this->from && $query->where($column, '>=', $this->from->toDateString());
        $this->to && $query->where($column, '<=', $this->to->toDateString());

        return $query;
    }

    /** Filter on a timestamp column, with the day boundaries of the agency. */
    public function onTime(Builder $query, string $column): Builder
    {
        $this->from && $query->where($column, '>=', agency()->localTime($this->from->toDateString()));
        $this->to && $query->where($column, '<', agency()->localTime($this->to->addDay()->toDateString()));

        return $query;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} First and last moment, for a whereBetween. */
    public function moments(): array
    {
        return [
            $this->from ? agency()->localTime($this->from->toDateString()) : CarbonImmutable::create(2000),
            $this->to ? agency()->localTime($this->to->addDay()->toDateString())->subSecond() : now()->addDay(),
        ];
    }

    public function label(): string
    {
        if ($this->from === null) {
            return $this->to === null ? 'All dates' : 'Until '.$this->to->format('j M Y');
        }
        if ($this->to === null) {
            return 'From '.$this->from->format('j M Y');
        }

        return $this->from->equalTo($this->to) ? $this->from->format('j M Y') : $this->from->format('j M').($this->from->year === $this->to->year ? '' : $this->from->format(' Y')).' to '.$this->to->format('j M Y');
    }

    public function toArray(): array
    {
        return ['key' => $this->key, 'from' => $this->from?->toDateString(), 'to' => $this->to?->toDateString(), 'label' => $this->label()];
    }

    private static function custom(?string $from, ?string $to): self
    {
        $read = fn (?string $value) => $value && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false ? CarbonImmutable::parse($value) : null;
        [$from, $to] = [$read($from), $read($to)];

        return $from && $to && $from->isAfter($to) ? new self('custom', $to, $from) : new self('custom', $from, $to);
    }
}
