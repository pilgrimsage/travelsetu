<?php

namespace App\Enums;

enum LeadStatus: string
{
    case New = 'new';
    case InfoPending = 'info_pending';
    case ReadyForItinerary = 'ready_for_itinerary';
    case ItinerarySent = 'itinerary_sent';
    case Negotiating = 'negotiating';
    case Won = 'won';
    case Lost = 'lost';
    case Dormant = 'dormant';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::InfoPending => 'Info pending',
            self::ReadyForItinerary => 'Ready for itinerary',
            self::ItinerarySent => 'Itinerary sent',
            self::Negotiating => 'Negotiating',
            self::Won => 'Won',
            self::Lost => 'Lost',
            self::Dormant => 'Dormant',
        };
    }

    public function isClosed(): bool
    {
        return in_array($this, [self::Lost, self::Dormant], true);
    }

    public function isOpen(): bool
    {
        return ! $this->isClosed() && $this !== self::Won;
    }

    /** @return array<int, string> */
    public static function openValues(): array
    {
        return array_values(array_map(fn (self $s) => $s->value, array_filter(self::cases(), fn (self $s) => $s->isOpen())));
    }
}
