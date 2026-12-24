<?php

namespace App\Models;

use App\Enums\Channel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * All messages with one contact on one channel.
 */
class Conversation extends TenantModel
{
    protected $attributes = ['kind' => 'traveller', 'ai_mode' => 'draft', 'is_starred' => false, 'unread_count' => 0, 'needs_human' => false];

    protected function casts(): array
    {
        return [
            'channel' => Channel::class, 'is_starred' => 'boolean', 'needs_human' => 'boolean', 'summary' => 'array',
            'last_message_at' => 'datetime', 'last_inbound_at' => 'datetime', 'summarised_at' => 'datetime',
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

    /** The trip a supplier conversation is about. */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** Suppliers never become leads and AI never answers them. */
    public function isSupplier(): bool
    {
        return $this->kind === 'supplier';
    }

    /**
     * Meta only allows free text within 24 hours of the person's last message.
     * After that WhatsApp needs an approved template.
     */
    public function isWithinReplyWindow(): bool
    {
        return ! $this->channel->hasReplyWindow()
            || ($this->last_inbound_at !== null && $this->last_inbound_at->gt(now()->subHours(24)));
    }
}
