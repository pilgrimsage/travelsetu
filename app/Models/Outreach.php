<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Outreach extends TenantModel
{
    protected $table = 'outreach';

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime', 'opened_at' => 'datetime', 'replied_at' => 'datetime',
            'booked_at' => 'datetime',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(AftersalesRule::class, 'aftersales_rule_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
