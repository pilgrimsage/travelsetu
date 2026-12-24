<?php

namespace App\Mail;

use App\Models\Message;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

class ConversationMail extends Mailable
{
    /** @param  Collection<int, Message>  $earlier  The mails before this one, newest first. */
    public function __construct(
        private readonly Message $item,
        private readonly string $fromAddress,
        private readonly string $fromName,
        private readonly string $messageId,
        private readonly Collection $earlier,
    ) {}

    public function envelope(): Envelope
    {
        $before = $this->earlier->first(fn (Message $mail) => filled($mail->subject))?->subject;
        $subject = $this->item->subject ?: ($before ? 'Re: '.preg_replace('/^(\s*re\s*:)+\s*/i', '', $before) : "A message from {$this->fromName}");

        return new Envelope(from: new Address($this->fromAddress, $this->fromName), subject: $subject);
    }

    /** The traveller's mail program uses these to keep a chat together, and other mail servers not to answer a machine. */
    public function headers(): Headers
    {
        $answers = $this->earlier->first(fn (Message $mail) => $mail->isIncoming());

        return new Headers($this->messageId, $this->earlier->reverse()->pluck('provider_message_id')->all(), array_filter([
            'In-Reply-To' => $answers ? "<{$answers->provider_message_id}>" : null,
            'Auto-Submitted' => $this->item->author === 'user' ? null : 'auto-generated',
        ]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.conversation', text: 'mail.conversation-text', with: [
            'body' => $this->item->outgoingText(),
            'agency' => agency(),
            'signature' => (string) agency()->setting('email.signature'),
            'links' => array_values(array_filter($this->item->attachments, fn (array $file) => isset($file['url']))),
        ]);
    }

    public function attachments(): array
    {
        return array_values(array_filter(array_map(
            fn (array $file) => isset($file['path'])
                ? Attachment::fromStorageDisk($file['disk'] ?? config('travelsetu.private_disk'), $file['path'])->as($file['name'] ?? 'attachment')
                : null,
            $this->item->attachments,
        )));
    }
}
