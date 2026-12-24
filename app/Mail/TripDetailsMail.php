<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Booking details for a colleague or a supplier. Sent from TravelSetu's own
 * mail account, with replies going to the agency.
 */
class TripDetailsMail extends Mailable
{
    use Queueable;

    /** @param array<int, array{label: string, url: string}> $links */
    public function __construct(
        public readonly int $agencyId,
        public readonly string $agencyName,
        private readonly string $title,
        private readonly string $text,
        private readonly array $links,
        private readonly ?string $replyAddress,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(config('mail.from.address'), $this->agencyName),
            replyTo: $this->replyAddress ? [new Address($this->replyAddress, $this->agencyName)] : [],
            subject: $this->title,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.details', with: ['title' => $this->title, 'text' => $this->text, 'links' => $this->links]);
    }
}
