<?php

namespace App\Models;

use App\Models\Concerns\FoundByNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    use FoundByNumber;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'price_monthly' => 'float', 'price_yearly' => 'float', 'highlights' => 'array', 'features' => 'array',
            'limits' => 'array', 'is_public' => 'boolean',
        ];
    }

    public function agencies(): HasMany
    {
        return $this->hasMany(Agency::class);
    }

    public function allows(string $feature): bool
    {
        return in_array($feature, $this->features, true);
    }

    /** null means there is no limit. */
    public function limit(string $key): ?int
    {
        return $this->limits[$key] ?? null;
    }

    public function price(string $cycle): float
    {
        return $cycle === 'yearly' ? ($this->price_yearly ?? $this->price_monthly * 12) : $this->price_monthly;
    }
}
