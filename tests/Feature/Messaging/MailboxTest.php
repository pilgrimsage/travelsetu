<?php

namespace Tests\Feature\Messaging;

use App\Enums\Channel;
use App\Jobs\ReadMail;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\Message;
use App\Services\Automation\ScheduledWork;
use App\Services\Messaging\Email\MailAccount;
use App\Services\Messaging\Email\MailReader;
use App\Services\Messaging\Outbox;
use App\Services\Notifications\NotificationCenter;
use DirectoryTree\ImapEngine\Exceptions\ImapConnectionFailedException;
use DirectoryTree\ImapEngine\Testing\FakeFolder;
use DirectoryTree\ImapEngine\Testing\FakeMailbox;
use DirectoryTree\ImapEngine\Testing\FakeMessage;
use ErrorException;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\RawMessage;
use Tests\TestCase;
use Throwable;

/** Email in both directions: answers land in the inbox, and private mail stays private. */
class MailboxTest extends TestCase
{
    private const KEYS = ['from_address' => 'hello@dasu.example', 'smtp_host' => 'mail.dasu.example', 'smtp_port' => '587', 'smtp_username' => 'hello@dasu.example', 'smtp_password' => 'very-secret', 'imap_host' => 'mail.dasu.example', 'imap_port' => ''];

    private FakeFolder $folder;

    /** @var array<int, string> What our mail server was asked to send. */
    public array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->folder = new class('INBOX') extends FakeFolder
        {
            public int $validity = 7;

            public function status(): array
            {
                return ['UIDNEXT' => (string) (max([0, ...array_map(fn ($m) => $m->uid(), $this->messages)]) + 1), 'UIDVALIDITY' => (string) $this->validity];
            }
        };
        $this->useServers(new FakeMailbox(folders: [$this->folder]));
    }

    private function useServers(FakeMailbox|Throwable $mailbox): void
    {
        $this->instance(MailAccount::class, new class($mailbox, $this) extends MailAccount
        {
            public function __construct(private readonly FakeMailbox|Throwable $box, private readonly MailboxTest $test) {}

            public function sender(Integration $integration): EsmtpTransport
            {
                return new class($this->test) extends EsmtpTransport
                {
                    public function __construct(private readonly MailboxTest $test)
                    {
                        parent::__construct('localhost', 25);
                    }

                    public function start(): void {}

                    public function send(RawMessage $message, $envelope = null): ?SentMessage
                    {
                        $this->test->sent[] = $message->toString();

                        return null;
                    }
                };
            }

            protected function mailbox(Integration $integration): ?FakeMailbox
            {
                if (! $integration->credential('imap_host')) {
                    return null;
                }

                return $this->box instanceof Throwable ? throw $this->box : $this->box;
            }
        });
    }

    private function connect(array $keys = self::KEYS)
    {
        return $this->actingAs($this->owner())->post(route('settings.integrations.connect', Integration::for('email')), $keys);
    }

    private function mail(string $from, string $text, array $headers = [], string $type = 'text/plain; charset=utf-8'): void
    {
        $uid = max([0, ...array_map(fn ($m) => $m->uid(), $this->folder->getMessages())]) + 1;
        $lines = collect($headers + ['Message-ID' => "<mail-{$uid}@traveller.example>", 'Subject' => 'Our trip', 'Date' => now()->subMinutes(20)->toRfc2822String(), 'From' => $from, 'To' => 'hello@dasu.example', 'MIME-Version' => '1.0', 'Content-Type' => $type]);
        $this->folder->addMessage(new FakeMessage($uid, [], $lines->map(fn ($value, $name) => "{$name}: {$value}")->implode("\r\n")."\r\n\r\n{$text}"));
    }

    private function read(): int
    {
        return app(MailReader::class)->read(Integration::for('email'));
    }

    public function test_an_answer_lands_in_the_chat_it_belongs_to(): void
    {
        $this->mail('Ritu Agarwal <ritu@traveller.example>', 'This one is older than the connection.');
        $lead = $this->lead(['name' => 'Ritu Agarwal', 'email' => 'ritu@traveller.example']);
        $this->connect()->assertSessionHasNoErrors();

        $chat = app(Outbox::class)->open($lead, Channel::Email);
        $question = app(Outbox::class)->send($chat, 'Is 12 April fine for you?', 'user', $this->owner(), ['subject' => 'Your Bhutan trip'])->fresh();
        $this->assertSame('sent', $question->status);

        // She answers from the address of her office.
        $this->mail('Ritu <r.agarwal@office.example>', "Yes, 12 April is fine.\r\n\r\nOn Wed, 10 Feb 2027 at 10:00, DASU <hello@dasu.example> wrote:\r\n> Is 12 April fine for you?", ['In-Reply-To' => "<{$question->provider_message_id}>", 'Subject' => 'Re: Your Bhutan trip']);
        $this->assertSame(1, $this->read());

        $answer = $chat->messages()->where('direction', 'in')->sole();
        $this->assertSame(['Yes, 12 April is fine.', 'Re: Your Bhutan trip', 'email', $lead->id], [$answer->body, $answer->subject, $answer->type, $answer->conversation->lead_id]);
        $this->assertStringContainsString('> Is 12 April fine', $answer->meta['whole']);
        $this->assertTrue($answer->sent_at->equalTo(now()->subMinutes(20)));
        $this->assertSame(0, $this->read(), 'It comes in once.');
        $this->assertSame([], $this->folder->getMessages()[1]->flags(), 'It stays unread in the mailbox.');

        // Our next mail joins the same chat in her mail program.
        app(Outbox::class)->send($chat->fresh(), 'Then I will book it.', 'user', $this->owner());
        $mail = end($this->sent);
        $this->assertStringContainsString('Subject: Re: Your Bhutan trip', $mail);
        $this->assertStringContainsString('In-Reply-To: <mail-2@traveller.example>', $mail);
        $this->assertMatchesRegularExpression('/^References: <'.preg_quote($question->provider_message_id).'>\s+<mail-2@traveller\.example>/m', $mail);
        $this->assertStringNotContainsString('Auto-Submitted', $mail);
    }

    public function test_mail_from_strangers_stays_private_until_the_agency_wants_it(): void
    {
        $this->connect();
        $this->mail('Bank <accounts@bank.example>', 'Your statement');
        $this->mail('Someone <someone@new.example>', 'We want to go to Bhutan in May, 2 adults.');
        $this->assertSame(0, $this->read());
        $this->assertSame([0, 2], [Message::query()->count(), Integration::for('email')->config['mailbox']['last']]);

        $this->patch(route('settings.integrations.new-people', Integration::for('email')), ['on' => true])->assertSessionHasNoErrors();
        $this->mail('Asha Pillai <asha@new.example>', 'We want to go to Bhutan in May, 2 adults.');
        // The contact form on the agency's own website.
        $this->mail('Website <hello@dasu.example>', 'Name: Vivek. Trip: Bali.', ['Reply-To' => 'Vivek Rao <vivek@new.example>']);
        $this->mail('Shop <no-reply@shop.example>', 'Your parcel is on the way');
        $this->assertSame(2, $this->read());
        $this->assertEqualsCanonicalizing(['asha@new.example', 'vivek@new.example'], Lead::query()->pluck('email')->all());
        $this->assertSame('Organic, Email', Lead::query()->first()->source);
    }

    public function test_newsletters_and_holiday_answers_are_left_alone(): void
    {
        $this->lead(['email' => 'ritu@traveller.example']);
        $this->connect();
        $this->mail('Ritu <ritu@traveller.example>', 'I am on holiday.', ['Auto-Submitted' => 'auto-replied']);
        $this->mail('Ritu <ritu@traveller.example>', 'Offers', ['List-Unsubscribe' => '<mailto:stop@traveller.example>']);
        $this->mail('Ritu <ritu@traveller.example>', 'Offers', ['Precedence' => 'bulk']);
        $this->mail('Us <hello@dasu.example>', 'A copy to ourselves');
        $this->mail('A colleague <'.$this->owner()->email.'>', 'Look at this');
        $this->assertSame(0, $this->read());
    }

    public function test_someone_known_from_another_channel_keeps_one_lead(): void
    {
        $lead = $this->lead(['name' => 'Farid Khan', 'email' => 'farid@traveller.example', 'channel' => 'whatsapp', 'phone' => '+91 55500 41002']);
        $customer = Customer::query()->create(['name' => 'Old Friend', 'email' => 'friend@traveller.example']);
        $this->connect();
        $this->mail('Farid <farid@traveller.example>', 'Here is my number.');
        $this->mail('Friend <friend@traveller.example>', 'We would like to travel again.');
        $this->assertSame(2, $this->read());
        $this->assertSame($lead->id, Conversation::query()->where('external_id', 'farid@traveller.example')->sole()->lead_id);
        $this->assertSame($customer->id, Conversation::query()->where('external_id', 'friend@traveller.example')->sole()->customer_id);
        $this->assertSame(2, Lead::query()->count());
    }

    public function test_files_are_kept_and_logos_are_not(): void
    {
        $this->lead(['email' => 'ritu@traveller.example']);
        $this->connect();
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";
        ob_start();
        imagepng(imagecreatetruecolor(40, 12));
        $logo = base64_encode((string) ob_get_clean());
        $this->mail('Ritu <ritu@traveller.example>', implode("\r\n", [
            '--b1', 'Content-Type: text/html; charset=utf-8', '', '<p>My passport is <b>here</b>.</p>',
            '--b1', 'Content-Type: image/png; name="logo.png"', 'Content-ID: <logo>', 'Content-Disposition: inline', 'Content-Transfer-Encoding: base64', '', $logo,
            '--b1', 'Content-Type: application/pdf; name="Ritu passport.pdf"', 'Content-Disposition: attachment; filename="Ritu passport.pdf"', 'Content-Transfer-Encoding: base64', '', base64_encode($pdf), '--b1--',
        ]), type: 'multipart/mixed; boundary="b1"');
        $this->assertSame(1, $this->read());

        $message = Message::query()->where('direction', 'in')->sole();
        $this->assertSame('My passport is here.', $message->body);
        $this->assertSame(['Ritu passport.pdf'], array_column($message->attachments, 'name'));
        $this->assertSame($pdf, Storage::disk(config('travelsetu.private_disk'))->get($message->attachments[0]['path']));
    }

    public function test_a_mail_that_came_back_is_marked_next_to_the_message(): void
    {
        $lead = $this->lead(['email' => 'wrong@traveller.example']);
        $this->connect();
        $message = app(Outbox::class)->send(app(Outbox::class)->open($lead, Channel::Email), 'Hello', 'user', $this->owner())->fresh();
        $report = fn (string $action) => "--b1\r\nContent-Type: text/plain\r\n\r\nSorry\r\n--b1\r\nContent-Type: message/delivery-status\r\n\r\nReporting-MTA: dns; mail\r\n\r\nAction: {$action}\r\nStatus: 5.1.1\r\nDiagnostic-Code: smtp; 550 5.1.1 The email account\r\n that you tried to reach does not exist\r\n--b1\r\nContent-Type: text/rfc822-headers\r\n\r\nMessage-ID: <{$message->provider_message_id}>\r\n--b1--";
        $this->mail('Mail <mailer-daemon@mail.example>', $report('delayed'), type: 'multipart/report; report-type=delivery-status; boundary="b1"');
        $this->read();
        $this->assertSame('sent', $message->fresh()->status);

        $this->mail('Mail <mailer-daemon@mail.example>', $report('failed'), type: 'multipart/report; report-type=delivery-status; boundary="b1"');
        $this->read();
        $this->assertSame('failed', $message->fresh()->status);
        $this->assertStringContainsString('550 5.1.1 The email account that you tried to reach does not exist', $message->fresh()->error);
    }

    public function test_one_broken_mail_does_not_hold_up_the_next(): void
    {
        $this->lead(['email' => 'ritu@traveller.example']);
        $this->connect();
        $this->folder->addMessage(new FakeMessage(1, [], "\xFF\xFE\r\n\r\n\0"));
        $this->mail('Ritu <ritu@traveller.example>', 'Hello');
        $this->assertSame(1, $this->read());
    }

    public function test_a_mailbox_that_is_made_anew_starts_from_now(): void
    {
        $this->lead(['email' => 'ritu@traveller.example']);
        $this->connect();
        $this->mail('Ritu <ritu@traveller.example>', 'Old mail that was copied to a new server');
        $this->folder->validity = 8;
        $this->assertSame(0, $this->read());
        $this->mail('Ritu <ritu@traveller.example>', 'New mail');
        $this->assertSame(1, $this->read());
    }

    public function test_a_mailbox_that_does_not_answer_is_shown_but_sending_goes_on(): void
    {
        $this->connect()->assertSessionHasNoErrors();
        $this->useServers(new ImapConnectionFailedException('Unable to connect to ssl://203.0.113.5:993 (Connection timed out)'));
        $this->read();
        $email = Integration::for('email');
        $this->assertSame('connected', $email->status);
        $this->assertStringContainsString('does not answer', $email->last_error);
        $this->assertStringContainsString('Answers by email are not coming in', json_encode(app(NotificationCenter::class)->for($this->owner())));

        $this->useServers(new FakeMailbox(folders: [$this->folder]));
        $this->read();
        $this->assertNull(Integration::for('email')->last_error);
    }

    public function test_changed_keys_go_on_reading_where_it_stopped(): void
    {
        $this->lead(['email' => 'ritu@traveller.example']);
        $this->connect();
        $this->mail('Ritu <ritu@traveller.example>', 'Sent while the password was wrong');
        $this->connect(['smtp_password' => 'new-secret'] + self::KEYS)->assertSessionHasNoErrors();
        $this->assertSame(1, $this->read());
    }

    public function test_a_mailbox_that_cannot_be_opened_is_not_connected(): void
    {
        $this->useServers(new ErrorException('stream_socket_enable_crypto(): Peer certificate CN did not match expected name'));
        $this->connect()->assertSessionHasErrors(['form' => 'New email can\'t be read. The mailbox has no safe line on this port. Check the host and the port with your mail provider.']);
        $this->assertSame('disconnected', Integration::for('email')->status);
        $this->connect(['smtp_port' => '6379'] + self::KEYS)->assertSessionHasErrors('smtp_port');
    }

    public function test_mail_is_only_read_for_agencies_that_gave_a_mailbox(): void
    {
        Queue::fake();
        $this->connect(['imap_host' => ''] + self::KEYS)->assertSessionHasNoErrors();
        app(ScheduledWork::class)->everyFiveMinutes();
        Queue::assertNotPushed(ReadMail::class);

        $this->connect()->assertSessionHasNoErrors();
        app(ScheduledWork::class)->everyFiveMinutes();
        Queue::assertPushed(ReadMail::class);
    }
}
