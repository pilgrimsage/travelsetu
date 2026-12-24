<?php

namespace App\Services\Messaging\Gateways;

use App\Mail\ConversationMail;
use App\Models\Conversation;
use App\Models\Integration;
use App\Models\Message;
use App\Services\Messaging\ChannelGateway;
use App\Services\Messaging\Email\MailAccount;
use App\Services\Messaging\Email\MailReader;
use App\Services\Messaging\SendFailed;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\View\Factory;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Sends email through the agency's own SMTP account and reads the answers from
 * its mailbox.
 */
class EmailGateway implements ChannelGateway
{
    public function __construct(
        private readonly MailAccount $account,
        private readonly MailReader $reader,
        private readonly Factory $views,
        private readonly Dispatcher $events,
    ) {}

    public function send(Conversation $conversation, Message $message, Integration $integration): string
    {
        $from = (string) $integration->credential('from_address');
        $id = Str::uuid().'@'.Str::after($from, '@');
        $earlier = $conversation->messages()->where('id', '<', $message->id)->where('provider', 'email')->whereNotNull('provider_message_id')->latest('id')->limit(10)->get();

        try {
            (new Mailer('agency', $this->views, $this->account->sender($integration), $this->events))
                ->to($conversation->external_id, $conversation->contact_name)->send(new ConversationMail($message, $from, agency()->name, $id, $earlier));
        } catch (TransportExceptionInterface $e) {
            throw new SendFailed('The mail server refused the message: '.Str::limit($e->getMessage(), 200), canRetry: true);
        }

        return $id;
    }

    public function check(Integration $integration): void
    {
        $sender = $this->account->sender($integration);
        try {
            $sender->start();
            $sender->stop();
        } catch (TransportExceptionInterface $e) {
            throw $this->account->explain($e, 'mail server');
        }

        try {
            $this->account->inbox($integration);
        } catch (SendFailed $e) {
            // Sending still works, so the channel stays on.
            throw new SendFailed(MailReader::PROBLEM.' '.$e->getMessage(), canRetry: true);
        }
    }

    public function listen(Integration $integration): void
    {
        $this->reader->startFromHere($integration);
    }
}
