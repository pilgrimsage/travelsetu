<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Appointment extends TenantModel
{
    /** Statuses that hold the time slot. */
    public const HOLDING = ['proposed', 'pending', 'confirmed'];

    protected $attributes = ['status' => 'pending', 'kind' => 'whatsapp_call', 'by_ai' => false, 'reminders' => '[]'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'by_ai' => 'boolean', 'reminders' => 'array'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $appointment) => $appointment->token ??= Str::random(40));
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeHolding(Builder $query): void
    {
        $query->whereIn('status', self::HOLDING);
    }

    /** The kind inside a sentence: "your video call", but still "your WhatsApp call". */
    public function kindInWords(): string
    {
        return str_starts_with($this->kindLabel(), 'WhatsApp') ? $this->kindLabel() : lcfirst($this->kindLabel());
    }

    public function kindLabel(): string
    {
        return ['whatsapp_call' => 'WhatsApp call', 'video_call' => 'Video call', 'office_visit' => 'Office visit', 'phone_call' => 'Phone call'][$this->kind] ?? $this->kind;
    }
}
