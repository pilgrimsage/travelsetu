<?php

namespace App\Services\Leads;

use App\Models\Lead;
use App\Models\LeadEvent;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Writes the lead's timeline: one line for each thing that happened.
 */
class LeadTimeline
{
    public const KINDS = ['enquiry', 'agreed', 'money', 'sent', 'chat', 'call', 'trip', 'review', 'status', 'transfer', 'step', 'note'];

    public function add(
        Lead|int $lead,
        string $kind,
        string $title,
        ?string $body = null,
        ?Model $source = null,
        bool $agreed = false,
        ?DateTimeInterface $at = null,
        array $meta = [],
        ?int $userId = null,
    ): LeadEvent {
        return LeadEvent::query()->create([
            'lead_id' => $lead instanceof Lead ? $lead->id : $lead,
            'user_id' => $userId ?? Auth::id(),
            'kind' => $kind,
            'title' => $title,
            'body' => $body,
            'source_type' => $source?->getMorphClass(),
            'source_id' => $source?->getKey(),
            'is_agreed' => $agreed,
            'happened_at' => $at ?? now(),
            'meta' => $meta,
        ]);
    }

    /** Freeze every open entry so it can be used as proof. Can't be undone. */
    public function lock(Lead $lead): int
    {
        return $lead->events()->whereNull('locked_at')->update(['locked_at' => now(), 'locked_by' => Auth::id()]);
    }

    /** Words a traveller uses to say yes, in English, Hindi and Hinglish. */
    public static function soundsAgreed(?string $text): bool
    {
        if ($text === null) {
            return false;
        }

        $no = '/\b(not|no|nahi|nahin|don\'?t|can\'?t|cancel|but|lekin)\b/iu';
        $yes = '/\b(approved|approve|confirmed|i confirm|we confirm|agreed|i agree|we agree|go ahead|book it|please book|done deal|final kar|final karo|haan|theek hai|thik hai|ok book|okay book|yes)\b/iu';

        return preg_match($yes, $text) === 1 && preg_match($no, $text) !== 1;
    }
}
