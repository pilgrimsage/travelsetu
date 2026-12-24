<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** From TravelSetu to somebody in an agency: the plan runs out, a rule paused an ad, a lead needs them. */
class NoticeMail extends Mailable
{
    use Queueable;

    public function __construct(
        private readonly string $title,
        private readonly string $text,
        private readonly string $link,
        private readonly string $button,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.notice', text: 'mail.notice-text', with: ['title' => $this->title, 'text' => $this->text, 'link' => $this->link, 'button' => $this->button]);
    }
}
