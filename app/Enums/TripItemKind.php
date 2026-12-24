<?php

namespace App\Enums;

/**
 * Things a trip is made of, and the extra fields each one asks for.
 */
enum TripItemKind: string
{
    case Hotel = 'hotel';
    case Transport = 'transport';
    case Guide = 'guide';
    case Train = 'train';
    case Flight = 'flight';
    case Permit = 'permit';
    case Activity = 'activity';
    case Other = 'other';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * Field list used by the form, the validator and the traveller papers.
     *
     * @return array<string, array{label: string, type: string, options?: array<int, string>}>
     */
    public function fields(): array
    {
        return match ($this) {
            self::Hotel => [
                'location' => ['label' => 'Location', 'type' => 'text'],
                'rooms' => ['label' => 'Rooms', 'type' => 'number'],
                'check_in' => ['label' => 'Check-in', 'type' => 'date'],
                'check_out' => ['label' => 'Check-out', 'type' => 'date'],
                'category' => ['label' => 'Category', 'type' => 'select', 'options' => ['3 Star', '4 Star', '5 Star', 'Resort', 'Homestay', 'Houseboat']],
                'room_type' => ['label' => 'Room type', 'type' => 'text'],
                'occupancy' => ['label' => 'Occupancy', 'type' => 'select', 'options' => ['Single', 'Double', 'Triple', 'Family']],
                'meal_plan' => ['label' => 'Meal plan', 'type' => 'select', 'options' => ['EP', 'CP', 'MAP', 'AP']],
            ],
            self::Transport => [
                'pickup' => ['label' => 'Pickup', 'type' => 'text'],
                'drop' => ['label' => 'Drop', 'type' => 'text'],
                'date' => ['label' => 'Date', 'type' => 'date'],
                'days' => ['label' => 'Days', 'type' => 'number'],
                'seats' => ['label' => 'Seats', 'type' => 'number'],
                'vehicles' => ['label' => 'No. of vehicles', 'type' => 'number'],
                'driver_name' => ['label' => 'Driver name', 'type' => 'text'],
                'driver_phone' => ['label' => 'Driver phone', 'type' => 'text'],
                'class' => ['label' => 'Type', 'type' => 'select', 'options' => ['AC Private', 'Non-AC Private', 'AC Shared', 'Non-AC Shared']],
            ],
            self::Guide => [
                'cities' => ['label' => 'Cities', 'type' => 'text'],
                'date' => ['label' => 'From', 'type' => 'date'],
                'days' => ['label' => 'Days', 'type' => 'number'],
                'phone' => ['label' => 'Phone', 'type' => 'text'],
                'language' => ['label' => 'Language', 'type' => 'select', 'options' => ['English', 'Hindi', 'Bengali', 'Local']],
                'guide_type' => ['label' => 'Type', 'type' => 'select', 'options' => ['Full trip', 'Per day', 'Driver guide']],
            ],
            self::Train => [
                'from' => ['label' => 'From', 'type' => 'text'],
                'to' => ['label' => 'To', 'type' => 'text'],
                'date' => ['label' => 'Date', 'type' => 'date'],
                'berths' => ['label' => 'Berths', 'type' => 'number'],
                'pnr' => ['label' => 'PNR', 'type' => 'text'],
                'berth_numbers' => ['label' => 'Berth numbers', 'type' => 'text'],
                'class' => ['label' => 'Class', 'type' => 'select', 'options' => ['1A', '2A', '3A', '3E', 'SL', 'CC', 'EC']],
                'ticket_status' => ['label' => 'Ticket status', 'type' => 'select', 'options' => ['Confirmed', 'RAC', 'Waitlist']],
            ],
            self::Flight => [
                'from' => ['label' => 'From', 'type' => 'text'],
                'to' => ['label' => 'To', 'type' => 'text'],
                'departure' => ['label' => 'Departure', 'type' => 'datetime'],
                'arrival' => ['label' => 'Arrival', 'type' => 'datetime'],
                'seats' => ['label' => 'Seats', 'type' => 'number'],
                'pnr' => ['label' => 'PNR', 'type' => 'text'],
                'baggage' => ['label' => 'Baggage', 'type' => 'text'],
                'class' => ['label' => 'Class', 'type' => 'select', 'options' => ['Economy', 'Premium Economy', 'Business', 'First']],
                'issued' => ['label' => 'Ticket', 'type' => 'select', 'options' => ['On hold', 'Issued']],
            ],
            self::Permit => [
                'country' => ['label' => 'Country', 'type' => 'text'],
                'people' => ['label' => 'People', 'type' => 'number'],
                'valid_from' => ['label' => 'Valid from', 'type' => 'date'],
                'valid_till' => ['label' => 'Valid till', 'type' => 'date'],
                'documents' => ['label' => 'Documents given', 'type' => 'text'],
                'processed_by' => ['label' => 'Processed by', 'type' => 'text'],
            ],
            self::Activity => [
                'location' => ['label' => 'Location', 'type' => 'text'],
                'date' => ['label' => 'Date', 'type' => 'date'],
                'slot' => ['label' => 'Time slot', 'type' => 'text'],
                'people' => ['label' => 'People', 'type' => 'number'],
                'inclusions' => ['label' => 'Inclusions', 'type' => 'text'],
                'class' => ['label' => 'Type', 'type' => 'select', 'options' => ['Private', 'Shared']],
            ],
            self::Other => [
                'location' => ['label' => 'Location', 'type' => 'text'],
                'date' => ['label' => 'Date', 'type' => 'date'],
            ],
        };
    }

    /** The date fields that place this item on the calendar, first one wins. */
    public function dateField(): string
    {
        return match ($this) {
            self::Hotel => 'check_in',
            self::Flight => 'departure',
            self::Permit => 'valid_from',
            default => 'date',
        };
    }

    public static function catalogue(): array
    {
        return array_map(fn (self $kind) => ['key' => $kind->value, 'label' => $kind->label(), 'fields' => $kind->fields()], self::cases());
    }
}
