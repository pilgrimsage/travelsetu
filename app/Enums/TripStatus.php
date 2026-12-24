<?php

namespace App\Enums;

enum TripStatus: string
{
    case AwaitingAdvance = 'awaiting_advance';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Travelling = 'travelling';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingAdvance => 'Awaiting advance',
            self::Preparing => 'Preparing',
            self::Ready => 'Ready',
            self::Travelling => 'Travelling',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }

    /** Trips the operations team works on. */
    public static function activeValues(): array
    {
        return [self::Preparing->value, self::Ready->value, self::Travelling->value];
    }

    /** Trips whose advance has been paid. */
    public static function bookedValues(): array
    {
        return [...self::activeValues(), self::Completed->value];
    }
}
