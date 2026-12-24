<?php

namespace App\Enums;

/**
 * Where a lead sits in the sales pipeline. Never set by hand: Lead works it
 * out from its own facts each time it is saved (see Lead::deriveStage()).
 */
enum PipelineStage: string
{
    case New = 'new';
    case Engaged = 'engaged';
    case Quoted = 'quoted';
    case Confirmed = 'confirmed';
    case Paid = 'paid';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Engaged => 'AI engaged',
            self::Quoted => 'Quoted',
            self::Confirmed => 'Confirmed',
            self::Paid => 'Paid',
            self::Lost => 'Lost',
        };
    }

    public function rank(): int
    {
        return array_search($this, self::cases(), true);
    }
}
