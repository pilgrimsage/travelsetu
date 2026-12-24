<?php

namespace App\Services\Trips;

use App\Enums\Channel;
use App\Exceptions\UserFacing;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\TripItem;
use App\Models\User;
use App\Services\Messaging\Outbox;

/**
 * Asks a supplier to hold something by email. The answers land in the same
 * inbox, marked as a supplier, and never become a lead.
 */
class SupplierDesk
{
    public function __construct(private readonly Outbox $outbox, private readonly TripDesk $trips) {}

    public function ask(TripItem $item, ?string $text, User $by): Message
    {
        if (blank($item->vendor_email)) {
            throw new UserFacing('Add the supplier\'s email address to this item first.');
        }
        $item->loadMissing('trip.customer');
        $conversation = Conversation::query()->firstOrCreate(
            ['channel' => Channel::Email, 'external_id' => mb_strtolower($item->vendor_email)],
            ['kind' => 'supplier', 'contact_name' => $item->vendor ?: $item->vendor_email, 'ai_mode' => 'off'],
        );
        if (! $conversation->isSupplier()) {
            throw new UserFacing('This email address belongs to a traveller, not a supplier.');
        }
        $conversation->update(['trip_id' => $item->trip_id]);

        $message = $this->outbox->send($conversation, $text ?: $this->text($item), 'user', $by, ['subject' => "Booking request {$item->trip->ref}, ".agency()->name]);
        if ($item->status === 'pending') {
            $this->trips->saveItem($item->trip, ['status' => 'requested'], $item);
        }

        return $message;
    }

    /** The request, written from the item's own fields. No selling price is ever in it. */
    public function text(TripItem $item): string
    {
        $lines = collect($item->kind->fields())
            ->map(fn (array $field, string $key) => filled($item->details[$key] ?? null) ? "{$field['label']}: ".(in_array($field['type'], ['date', 'datetime'], true) ? date($field['type'] === 'date' ? 'j M Y' : 'j M Y, H:i', strtotime((string) $item->details[$key])) : $item->details[$key]) : null)
            ->filter()->implode("\n");

        return "Hello,\n\nPlease confirm this booking for {$item->trip->customer->name}, {$item->trip->people()} people.\n\n{$item->kind->label()}: {$item->name}\n{$lines}\n\nPlease reply with the booking reference and your best net rate.\n\nThank you,\n".agency()->name;
    }
}
