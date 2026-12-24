<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Call extends TenantModel
{
    public const STAGES = [
        'nudge' => '3-hour nudge', 'follow_up' => '1-day follow-up', 'ai_call' => 'AI call', 'human' => 'Human agent',
        'after_booking' => 'After booking', 'remarketing' => 'Remarketing', 'requested' => 'Customer requested',
    ];

    public const OUTCOMES = [
        'connected' => 'Connected', 'no_answer' => 'No answer', 'callback' => 'Callback requested',
        'not_interested' => 'Not interested', 'wrong_number' => 'Wrong number',
    ];

    protected $attributes = [
        'status' => 'done', 'duration_seconds' => 0, 'collected' => '[]', 'missing' => '[]', 'highlights' => '[]',
        'transcript' => '[]', 'provider' => 'manual',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_for' => 'datetime', 'started_at' => 'datetime', 'next_step_at' => 'datetime', 'promise_kept_at' => 'datetime',
            'collected' => 'array', 'missing' => 'array', 'highlights' => 'array', 'transcript' => 'array', 'consent_given' => 'boolean',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
