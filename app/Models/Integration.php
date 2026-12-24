<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * A connection to an outside service. Credentials are encrypted in the
 * database and are never sent to the browser.
 */
class Integration extends TenantModel
{
    protected $attributes = ['status' => 'disconnected', 'config' => '{}'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'config' => 'array', 'checked_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $integration) => $integration->webhook_key ??= Str::random(40));
    }

    public static function for(string $provider): ?self
    {
        return static::query()->where('provider', $provider)->first();
    }

    public function credential(string $key): ?string
    {
        return $this->credentials[$key] ?? null;
    }

    /** An own account is behind it, also while its keys need to be renewed. */
    public function scopeLinked(Builder $query): void
    {
        $query->whereIn('status', ['connected', 'error']);
    }

    public function isLinked(): bool
    {
        return in_array($this->status, ['connected', 'error'], true);
    }

    /** Real keys are saved and the last check passed. */
    public function isLive(): bool
    {
        return $this->status === 'connected';
    }

    /** Works inside TravelSetu only: nothing leaves the server. */
    public function isSandbox(): bool
    {
        return $this->status === 'sandbox';
    }

    public function isUsable(): bool
    {
        return $this->isLive() || $this->isSandbox();
    }

    /** The word the agency types next to our address, so the other side knows it is ours. */
    public function webhookToken(): string
    {
        return substr(hash_hmac('sha256', $this->webhook_key, (string) config('app.key')), 0, 32);
    }

    /** The first event has come in, so the last step of connecting is done. */
    public function webhookArrived(): void
    {
        isset($this->config['webhook_at']) || $this->remember('webhook_at', now()->toIso8601String());
    }

    /** Set one value in the config. Jobs and people write here at the same time, so the rest is left alone. */
    public function remember(string $key, mixed $value): void
    {
        static::query()->whereKey($this->id)->update(["config->{$key}" => $value]);
        $this->config = [$key => $value] + $this->config;
        $this->syncOriginalAttribute('config');
    }

    public function definition(): array
    {
        return config("travelsetu.integrations.{$this->provider}", []);
    }
}
