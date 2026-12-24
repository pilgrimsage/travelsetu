<?php

namespace App\Services\Trips;

use App\Enums\Channel;
use App\Exceptions\UserFacing;
use App\Mail\TripDetailsMail;
use App\Models\Delivery;
use App\Models\Trip;
use App\Models\TripFile;
use App\Models\TripItem;
use App\Models\User;
use App\Services\Leads\LeadTimeline;
use App\Services\Messaging\Outbox;
use App\Services\Payments\Papers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/**
 * Sends papers for a trip: the final travel pack, booking details, or a polite
 * request for what is missing. Every send is kept in "deliveries".
 *
 * Supplier and internal files can never be part of anything sent from here.
 */
class TravelPack
{
    public function __construct(
        private readonly TripReadiness $readiness,
        private readonly Outbox $outbox,
        private readonly Papers $papers,
        private readonly LeadTimeline $timeline,
    ) {}

    /** What can be sent for a trip. "key" is what the form posts back. */
    public function contents(Trip $trip): array
    {
        $trip->loadMissing(['files', 'papers', 'itineraryVersion']);
        $rows = [];
        if ($trip->itineraryVersion) {
            $rows[] = ['key' => 'itinerary', 'label' => 'Itinerary PDF', 'group' => 'Itinerary', 'url' => route('public.itinerary.pdf', $trip->itineraryVersion->token)];
        }
        foreach ($trip->papers->whereNull('voided_at') as $paper) {
            $rows[] = ['key' => "paper-{$paper->id}", 'label' => Papers::KINDS[$paper->kind].' '.$paper->number, 'group' => 'Money', 'url' => $this->papers->link($paper)];
        }
        foreach ($trip->files->where('for_traveller', true) as $file) {
            $rows[] = ['key' => "file-{$file->id}", 'label' => $file->name, 'group' => 'Tickets and vouchers', 'url' => $this->fileLink($file)];
        }

        return $rows;
    }

    public function approve(Trip $trip, User $by): void
    {
        $this->mustNotBeBlocked($trip);
        $trip->update(['pack_approved_at' => now(), 'pack_approved_by' => $by->id]);
    }

    /** Send the whole pack to the traveller. */
    public function sendPack(Trip $trip, Channel $channel, ?string $text, User $by): Delivery
    {
        $this->mustNotBeBlocked($trip);
        if ($trip->pack_approved_at === null) {
            throw new UserFacing('Approve the pack first, then send it.');
        }

        $body = trim(($text ?: "Hi {$trip->customer->firstName()}, your travel pack for {$trip->title} is ready. It has your itinerary, vouchers, tickets and emergency contacts.")
            ."\n\n".route('public.trip', $trip->portal_token));

        return DB::transaction(function () use ($trip, $channel, $body, $by) {
            $delivery = $this->toTraveller($trip, 'pack', $channel, $body, $this->contents($trip), $by, 'Travel pack sent');
            $trip->update(['pack_sent_at' => now()]);

            return $delivery;
        });
    }

    /**
     * Send booking details and chosen papers to the traveller, a colleague or
     * someone else, such as a driver.
     *
     * @param  array{audience: string, channel?: string, user_id?: ?int, email?: ?string, message: string, items?: array<int, string>}  $data
     */
    public function sendDetails(Trip $trip, array $data, User $by): Delivery
    {
        $items = array_values(array_filter($this->contents($trip), fn (array $row) => in_array($row['key'], $data['items'] ?? [], true)));

        if ($data['audience'] === 'traveller') {
            return $this->toTraveller($trip, 'booking', Channel::from($data['channel']), $data['message'], $items, $by, 'Booking details sent');
        }

        $address = $data['audience'] === 'team' ? User::query()->findOrFail($data['user_id'])->email : (string) ($data['email'] ?? '');
        if ($address === '') {
            throw new UserFacing('Type an email address.');
        }
        Mail::to($address)->queue(new TripDetailsMail(agency()->id, agency()->name, "{$trip->title}, {$trip->ref}", $data['message'], array_map(fn ($row) => ['label' => $row['label'], 'url' => $row['url']], $items), agency()->support_email));

        return $this->record($trip, 'booking', $data['audience'], $address, 'email', $data['message'], $items, null, $by);
    }

    /** One message that lists every missing paper, with the upload link. */
    public function askForMissing(Trip $trip, ?string $text = null, ?User $by = null): ?Delivery
    {
        $missing = $this->readiness->missingList($trip);
        if ($missing === []) {
            throw new UserFacing('Nothing is missing on this trip.');
        }
        $lead = $trip->lead ?? throw new UserFacing('This trip has no lead to write to.');
        $body = $text ?: $this->askText($trip, $missing);

        [$message, $reason] = $this->outbox->reach($lead, $body, ['subject' => "Documents for {$trip->title}", 'starts_ladder' => false], $by ? 'user' : 'system', $by);
        if ($message === null) {
            throw new UserFacing($reason ?? 'The message could not be sent.');
        }
        $this->timeline->add($lead, 'sent', 'Asked for travel documents', implode("\n", $missing), $trip);

        return $this->record($trip, 'ask', 'traveller', $message->conversation->contact_name, $message->conversation->channel->value, $body, [], $message->id, $by);
    }

    public function askText(Trip $trip, ?array $missing = null): string
    {
        $missing ??= $this->readiness->missingList($trip);

        return "Hi {$trip->customer->firstName()}, for {$trip->title} we still need:\n- ".implode("\n- ", $missing)
            ."\n\nYou can upload clear photos here, it takes two minutes: ".route('public.trip', $trip->portal_token);
    }

    /** Plain text summary of what is booked. Never contains costs. */
    public function detailsText(Trip $trip): string
    {
        $trip->loadMissing('items');
        $lines = ["{$trip->title}, booking {$trip->ref}", $trip->starts_on->format('j M Y').' to '.$trip->ends_on->format('j M Y').", {$trip->people()} travellers", ''];

        foreach ($trip->items->where('status', '<>', 'cancelled') as $item) {
            /** @var TripItem $item */
            $date = $item->happensOn();
            $lines[] = '- '.$item->kind->label().': '.$item->name.($date ? ', '.$date->format('j M') : '')
                .($item->isConfirmed() ? ($item->reference ? ", reference {$item->reference}" : ', booked') : ', to be confirmed');
        }

        return implode("\n", $lines);
    }

    public function fileLink(TripFile $file): string
    {
        return URL::temporarySignedRoute('public.file', now()->addDays(60), ['agency' => agency()->id, 'file' => $file->id]);
    }

    private function toTraveller(Trip $trip, string $kind, Channel $channel, string $body, array $items, User $by, string $title): Delivery
    {
        $conversation = ($trip->lead ? $this->outbox->open($trip->lead, $channel) : $this->outbox->openForCustomer($trip->customer, $channel))
            ?? throw new UserFacing("This traveller has no {$channel->label()} contact.");

        $message = $this->outbox->send($conversation, $body, 'user', $by, [
            'subject' => "{$trip->title}, ".agency()->name, 'starts_ladder' => false,
            'attachments' => array_map(fn ($row) => ['name' => $row['label'], 'url' => $row['url']], $items),
        ]);
        if ($trip->lead) {
            $this->timeline->add($trip->lead, 'sent', $title, implode("\n", array_column($items, 'label')), $trip);
        }

        return $this->record($trip, $kind, 'traveller', $conversation->contact_name, $channel->value, $body, $items, $message->id, $by);
    }

    private function record(Trip $trip, string $kind, string $audience, string $recipient, string $channel, string $body, array $items, ?int $messageId, ?User $by): Delivery
    {
        return $trip->deliveries()->create([
            'message_id' => $messageId, 'sent_by' => $by?->id, 'kind' => $kind, 'audience' => $audience, 'recipient' => $recipient,
            'channel' => $channel, 'items' => array_column($items, 'label'), 'message' => $body,
        ]);
    }

    private function mustNotBeBlocked(Trip $trip): void
    {
        $stop = collect($this->readiness->for($trip)['checks'])->firstWhere('level', 'stop');
        if ($stop !== null) {
            throw new UserFacing("The pack is blocked. {$stop['title']}: {$stop['detail']}");
        }
    }
}
