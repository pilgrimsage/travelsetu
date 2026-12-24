<?php

namespace App\Models;

use App\Models\Concerns\FoundByNumber;
use App\Models\Concerns\KeepsTimeInUtc;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A travel agency that uses TravelSetu. This is the tenant.
 */
class Agency extends Model
{
    use FoundByNumber, KeepsTimeInUtc, SoftDeletes;

    protected $guarded = ['id'];

    protected $attributes = [
        'status' => 'trial', 'timezone' => 'Asia/Kolkata', 'currency' => 'INR', 'country' => 'IN',
        'settings' => '{}', 'card' => '{}',
    ];

    /** Statuses in which an agency can use the app and its timed work runs. */
    public const WORKING = ['trial', 'active', 'past_due'];

    /** Hours in which automatic messages may go out, in the agency's own time. */
    public const MESSAGES_FROM = 9;

    public const MESSAGES_UNTIL = 21;

    private ?array $mergedSettings = null;

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime', 'suspended_at' => 'datetime', 'settings' => 'array', 'card' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $agency) => $agency->mergedSettings = null);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->latestOfMany();
    }

    /** One of the agency's settings, or the product default for it. */
    public function setting(string $key, mixed $default = null): mixed
    {
        $this->mergedSettings ??= self::overlay(config('travelsetu.defaults'), $this->settings ?? []);

        return data_get($this->mergedSettings, $key, $default);
    }

    public function allSettings(): array
    {
        $this->setting('booking');

        return $this->mergedSettings;
    }

    public function putSettings(array $values): void
    {
        $this->settings = self::overlay($this->settings ?? [], $values);
        $this->save();
    }

    /** The free days. They go on until their last day when a plan is paid early. */
    public function isTrying(): bool
    {
        return $this->status === 'trial' || ($this->status === 'active' && $this->trial_ends_at?->isFuture());
    }

    public function allows(string $feature): bool
    {
        // Everything is open during the trial, so an agency can try it all.
        return $this->isTrying() || $this->plan->allows($feature);
    }

    /** "Made with TravelSetu" on pages and papers for travellers. */
    public function showsBadge(): bool
    {
        return $this->status === 'trial' || ! $this->plan->allows('white_label');
    }

    public function limit(string $key): ?int
    {
        return $this->isTrying() ? config("travelsetu.trial_limits.{$key}") : $this->plan->limit($key);
    }

    /** Suspended and cancelled agencies can sign in to pay, nothing else. */
    public function canWork(): bool
    {
        return in_array($this->status, self::WORKING, true);
    }

    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone);
    }

    /** Today's date where the agency is, as a plain date in UTC. */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->now()->toDateString());
    }

    /** Turn a local date and time typed by a person into the stored moment. */
    public function localTime(string $dateTime): CarbonImmutable
    {
        return CarbonImmutable::parse($dateTime, $this->timezone)->utc();
    }

    /** The same moment, or the next morning when it falls at night. */
    public function daytime(CarbonImmutable $at): CarbonImmutable
    {
        $local = $at->setTimezone($this->timezone);
        $morning = $local->setTime(self::MESSAGES_FROM, $local->minute);

        return match (true) {
            $local->hour < self::MESSAGES_FROM => $morning->utc(),
            $local->hour >= self::MESSAGES_UNTIL => $morning->addDay()->utc(),
            default => $at,
        };
    }

    public function money(float|int|string|null $amount, ?string $currency = null): string
    {
        return Money::format($amount, $currency ?? $this->currency);
    }

    public function addressLines(): array
    {
        return array_values(array_filter([
            $this->address_line,
            trim(implode(' ', array_filter([$this->city, $this->postal_code]))),
            $this->state,
        ]));
    }

    /** Lists are replaced whole, keyed arrays are merged. */
    private static function overlay(array $base, array $over): array
    {
        foreach ($over as $key => $value) {
            $base[$key] = is_array($value) && ! array_is_list($value) && isset($base[$key]) && is_array($base[$key]) && ! array_is_list($base[$key])
                ? self::overlay($base[$key], $value)
                : $value;
        }

        return $base;
    }
}
