<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent by TravelSetu itself, not through the agency's own mail server. */
class TeamInvitationMail extends Mailable
{
    public function __construct(
        private readonly string $inviter,
        private readonly string $agencyName,
        private readonly string $roleName,
        private readonly string $link,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->inviter} invited you to {$this->agencyName} on TravelSetu");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.invitation', text: 'mail.invitation-text', with: ['inviter' => $this->inviter, 'agencyName' => $this->agencyName, 'roleName' => $this->roleName, 'link' => $this->link]);
    }
}
