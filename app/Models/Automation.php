<?php

namespace App\Models;

use App\Services\Automation\OwnRules;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Automation extends TenantModel
{
    protected $attributes = ['enabled' => true, 'config' => '{}', 'runs' => 0, 'is_own' => false];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'config' => 'array', 'last_run_at' => 'datetime', 'is_own' => 'boolean'];
    }

    /** False when the rule needs a feature the plan does not have. It then never runs. */
    public function isInPlan(): bool
    {
        if ($this->is_own) {
            return OwnRules::isInPlan($this->config);
        }
        $feature = array_column(config('travelsetu.automations'), 'feature', 'key')[$this->key] ?? null;

        return $feature === null || agency()->allows($feature);
    }

    public function runs(): bool
    {
        return $this->enabled && $this->isInPlan();
    }

    /** The rule in words, "when" or "then", with this agency's own numbers in it. */
    public function words(string $part): string
    {
        if ($this->is_own) {
            return OwnRules::words($this, $part);
        }

        return (string) preg_replace_callback('/\{(\w+)(\|money)?\}/', fn (array $m) => match ($m[1]) {
            // These two are chosen on another tab of Settings.
            'reminder_hours' => self::times(agency()->setting('booking.reminder_hours'), 'hour'),
            'reminder_days' => self::times(agency()->setting('payments.reminder_days'), 'day'),
            default => isset($m[2]) ? agency()->money($this->config[$m[1]] ?? 0) : (string) ($this->config[$m[1]] ?? 0),
        }, $this->{"{$part}_text"});
    }

    /** "24 hours and 1 hour", or "Never" when nothing is chosen. */
    private static function times(array $numbers, string $unit): string
    {
        return collect($numbers)->map(fn ($n) => "{$n} ".Str::plural($unit, (int) $n))->join(', ', ' and ') ?: 'Never';
    }

    public function history(): HasMany
    {
        return $this->hasMany(AutomationRun::class);
    }
}
