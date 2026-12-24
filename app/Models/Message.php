<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

class Message extends TenantModel
{
    protected $attributes = ['type' => 'text', 'status' => 'sent', 'attachments' => '[]', 'meta' => '{}'];

    protected function casts(): array
    {
        return [
            'attachments' => 'array', 'meta' => 'array', 'sent_at' => 'datetime', 'delivered_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeReal(Builder $query): void
    {
        $query->where('status', '<>', 'draft');
    }

    /** The text that goes out. One-time codes are kept encrypted, out of the inbox. */
    public function outgoingText(): string
    {
        return isset($this->meta['secret']) ? decrypt($this->meta['secret']) : (string) $this->body;
    }

    /**
     * Links an outside service can fetch. Private files get a signed link that
     * stops working after a week.
     *
     * @return array<int, array{name: string, mime: ?string, url: string}>
     */
    public function attachmentLinks(): array
    {
        return array_values(array_filter(array_map(fn (array $file, int $i) => [
            'name' => $file['name'] ?? 'file', 'mime' => $file['mime'] ?? null,
            'url' => $file['url'] ?? (isset($file['path']) ? URL::temporarySignedRoute('public.attachment', now()->addWeek(), [$this->agency_id, $this->id, $i]) : null),
        ], $this->attachments, array_keys($this->attachments)), fn (array $file) => $file['url'] !== null));
    }

    public function isIncoming(): bool
    {
        return $this->direction === 'in';
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }
}
