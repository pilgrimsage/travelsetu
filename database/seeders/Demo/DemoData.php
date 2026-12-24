<?php

namespace Database\Seeders\Demo;

use App\Models\Lead;
use App\Models\Trip;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The demo content and its clock. Every date in the JSON is a number of days
 * from today, so the demo always looks current. Text can hold {{+12|j F}},
 * which becomes the date 12 days from now.
 */
class DemoData
{
    public readonly array $rows;

    public readonly CarbonImmutable $today;

    /** @var array<string, User> by first name, lower case */
    public array $team = [];

    /** @var array<int, Lead> by the number used in the JSON */
    public array $leads = [];

    /** @var array<int, Trip> by the number of the lead */
    public array $trips = [];

    public function __construct()
    {
        $this->rows = json_decode(file_get_contents(database_path('data/demo/agency.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->today = agency()->today();
    }

    /** A moment as the agency's clock shows it, never in the future for past days. */
    public function at(int $day, string $time = '11:00'): CarbonImmutable
    {
        $at = agency()->localTime($this->today->addDays($day)->toDateString().' '.$time);
        $real = CarbonImmutable::createFromTimestamp(time());

        return $day <= 0 && $at->gt($real) ? $real->subMinutes(3) : $at;
    }

    /** A deadline, which may still be ahead today. */
    public function due(int $day, string $time = '18:00'): CarbonImmutable
    {
        return agency()->localTime($this->today->addDays($day)->toDateString().' '.$time);
    }

    public function date(int $day): CarbonImmutable
    {
        return $this->today->addDays($day);
    }

    /** Fill in the dates of a text, or of every text in an array. */
    public function fill(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map($this->fill(...), $value);
        }

        return is_string($value)
            ? preg_replace_callback('/\{\{([+-]\d+)(?:\|([^}]+))?\}\}/', fn ($m) => $this->today->addDays((int) $m[1])->format($m[2] ?? 'Y-m-d'), $value)
            : $value;
    }

    /** Do something as if it were that moment. */
    public function travel(CarbonImmutable $moment, callable $work): mixed
    {
        CarbonImmutable::setTestNow($moment);

        try {
            return $work();
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
