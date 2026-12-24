<?php

namespace App\Services\Messaging\Email;

use App\Enums\Channel;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use App\Services\Messaging\Inbound;
use App\Services\Messaging\IncomingFiles;
use App\Services\Messaging\SendFailed;
use Carbon\CarbonInterface;
use DirectoryTree\ImapEngine\Attachment;
use DirectoryTree\ImapEngine\Exceptions\Exception as MailboxException;
use DirectoryTree\ImapEngine\FolderInterface;
use DirectoryTree\ImapEngine\MessageInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Throwable;

/**
 * Brings the answers from the agency's mailbox into the inbox.
 *
 * Of a new mail only the top lines are read: who wrote it, and what it answers.
 * It is opened when it belongs to a person the agency already knows. All other
 * mail stays private, and nothing in the mailbox changes: no mail is marked as
 * read, moved or deleted.
 */
class MailReader
{
    /** How a problem with reading starts, so the next good read can take it away again. */
    public const PROBLEM = 'New email can\'t be read.';

    private const AT_ONCE = 50;

    private const MAX_BYTES = 30 * 1024 * 1024;

    private const MAX_FILES = 10;

    /** Pictures below this size inside a mail are logos and signatures. */
    private const LOGO_BYTES = 20 * 1024;

    private const NOT_FILES = ['application/pgp-signature', 'application/pkcs7-signature', 'application/x-pkcs7-signature', 'application/ms-tnef'];

    public function __construct(private readonly MailAccount $account, private readonly Inbound $inbound, private readonly IncomingFiles $files) {}

    /**
     * Remember where the mailbox stands now, so old mail is never brought in.
     * With the same mailbox as before, reading goes on where it stopped.
     *
     * @throws SendFailed
     */
    public function startFromHere(Integration $integration): void
    {
        try {
            $status = $this->account->inbox($integration)?->status();
        } catch (MailboxException $e) {
            throw $this->account->explain($e, 'mailbox');
        }
        $others = Arr::except($integration->config, 'mailbox');
        if ($status === null) {
            $integration->config = $others;

            return;
        }
        $place = ['of' => $this->nameOf($integration), 'validity' => (int) $status['UIDVALIDITY'], 'last' => (int) $status['UIDNEXT'] - 1];
        $known = $integration->config['mailbox'] ?? null;
        $isSame = $known !== null && $known['of'] === $place['of'] && $known['validity'] === $place['validity'];

        $integration->config = ['mailbox' => $isSame ? $known : $place] + $others;
    }

    /** Read what is new. A problem is shown on the connection card and tried again the next time. */
    public function read(Integration $integration): int
    {
        try {
            $count = $this->readNew($integration);
        } catch (MailboxException|SendFailed $e) {
            $why = $e instanceof SendFailed ? $e : $this->account->explain($e, 'mailbox');
            $integration->update(['last_error' => Str::limit(self::PROBLEM.' '.$why->getMessage(), 480)]);

            return 0;
        }
        $this->remember($integration, ['read_at' => now()->toIso8601String()]);
        if (str_starts_with((string) $integration->last_error, self::PROBLEM)) {
            $integration->update(['last_error' => null]);
        }

        return $count;
    }

    private function readNew(Integration $integration): int
    {
        $inbox = $this->account->inbox($integration);
        if ($inbox === null) {
            return 0;
        }
        $status = $inbox->status();
        $place = $integration->config['mailbox'] ?? null;
        if ($place === null || $place['validity'] !== (int) $status['UIDVALIDITY']) {
            // The mailbox was made anew, so the old numbers mean nothing.
            $this->startFromHere($integration);
            $this->remember($integration, $integration->config['mailbox']);

            return 0;
        }
        if ((int) $status['UIDNEXT'] - 1 <= $place['last']) {
            return 0;
        }

        $count = 0;
        $heads = $inbox->messages()->uid($place['last'] + 1, INF)->withHeaders()->withSize()->leaveUnread()->oldest()->limit(self::AT_ONCE)->get();
        foreach ($heads as $head) {
            // Asked for "everything after the last one", a server without news answers with the last one.
            if ($head->uid() <= $place['last']) {
                continue;
            }
            try {
                $count += (int) $this->take($inbox, $head, $integration);
            } catch (MailboxException $e) {
                throw $e;
            } catch (Throwable $e) {
                // One strange mail must not hold up the ones behind it.
                report($e);
            }
            $this->remember($integration, ['last' => $head->uid()]);
        }

        return $count;
    }

    private function take(FolderInterface $inbox, MessageInterface $head, Integration $integration): bool
    {
        if ($this->isReturned($head)) {
            $this->markReturned((string) $this->open($inbox, $head));

            return false;
        }
        $person = $this->isAutomatic($head) ? null : $this->personBehind($head, $integration);
        $id = trim((string) $head->messageId(), '<> ') ?: "{$head->uid()}.{$integration->config['mailbox']['validity']}@{$this->nameOf($integration)}";
        if ($person === null || Message::query()->where('provider', 'email')->where('provider_message_id', $id)->exists()) {
            return false;
        }

        $subject = Str::limit(trim((string) $head->subject()), 250) ?: null;
        $isTooBig = $head->size() > self::MAX_BYTES;
        $mail = $isTooBig ? null : $this->open($inbox, $head);
        $whole = $isTooBig ? 'This email is too large to show here. Open it in your own mailbox.' : MailText::whole($mail->text(), $mail->html());
        $words = MailText::answer($whole, $subject);

        $this->inbound->receive(Channel::Email, $person['address'], $person['name'], $words ?: null, [
            'provider' => 'email', 'provider_message_id' => $id, 'subject' => $subject, 'sent_at' => $this->writtenAt($head),
            'attachments' => $mail === null ? [] : $this->filesIn($mail), 'answer' => ! $isTooBig, 'meta' => $words === $whole ? [] : ['whole' => Str::limit($whole, 20000)],
        ]);

        return true;
    }

    /**
     * Whose mail is it? Null when it is none of our business.
     *
     * @return ?array{address: string, name: ?string}
     */
    private function personBehind(MessageInterface $head, Integration $integration): ?array
    {
        $writers = collect([$head->from(), $head->replyTo()])->filter()
            ->map(fn ($writer) => ['address' => mb_strtolower(trim($writer->email())), 'name' => trim($writer->name(), "\"' ") ?: null])
            ->reject(fn (array $writer) => $this->isOurs($writer['address'], $integration))->values();
        if ($writers->isEmpty()) {
            return null;
        }

        // An answer to a mail of ours belongs to that chat, also when it comes from another address.
        $chat = Conversation::query()->whereHas('messages', fn ($q) => $q->where('provider', 'email')->where('direction', 'out')->whereIn('provider_message_id', $this->answers($head)))->first();
        if ($chat !== null) {
            return ['address' => $chat->external_id, 'name' => $chat->contact_name];
        }
        if ($known = $writers->first(fn (array $writer) => $this->isKnown($writer['address']))) {
            return $known;
        }

        // The contact form of a website writes from its own address and names the traveller under "Reply to".
        $new = $writers->last();
        $isPerson = filter_var($new['address'], FILTER_VALIDATE_EMAIL) && ! $this->isRobot($new['address']);

        return ($integration->config['new_people'] ?? false) && $isPerson ? $new : null;
    }

    private function isKnown(string $address): bool
    {
        return Conversation::query()->where('channel', Channel::Email)->where('external_id', $address)->exists()
            || Lead::query()->where('email', $address)->exists() || Customer::query()->where('email', $address)->exists();
    }

    /** The agency itself or someone in the team. */
    private function isOurs(string $address, Integration $integration): bool
    {
        $own = array_map(mb_strtolower(...), [(string) $integration->credential('from_address'), $this->account->mailboxUser($integration)]);

        return $address === '' || in_array($address, $own, true) || User::query()->where('email', $address)->where('is_active', true)->exists();
    }

    /** Newsletters, notifications and "I am on holiday" answers. */
    private function isAutomatic(MessageInterface $head): bool
    {
        $says = fn (string $name) => mb_strtolower(trim((string) $head->header($name)?->getRawValue()));

        return ! in_array($says('Auto-Submitted'), ['', 'no'], true) || in_array($says('Precedence'), ['bulk', 'list', 'junk', 'auto_reply'], true)
            || collect(['List-Id', 'List-Unsubscribe', 'X-Autoreply', 'X-Autorespond'])->contains(fn (string $name) => $says($name) !== '');
    }

    private function isRobot(string $address): bool
    {
        return (bool) preg_match('/^(no-?reply|do-?not-?reply|mailer-daemon|postmaster|bounces?|notifications?)([+._-][^@]*)?@/', $address);
    }

    /** The mail server tells us that a mail could not be delivered. */
    private function isReturned(MessageInterface $head): bool
    {
        return (bool) preg_match('/report-type\s*=\s*"?delivery-status/i', (string) $head->header('Content-Type')?->getRawValue())
            || (bool) preg_match('/^(mailer-daemon|postmaster)@/i', (string) $head->from()?->email());
    }

    private function markReturned(string $report): void
    {
        // "Delayed" means that the server is still trying.
        if (preg_match('/^Action:\s*(\w+)/mi', $report, $action) && strtolower($action[1]) !== 'failed') {
            return;
        }
        preg_match_all('/\b[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}@[a-z0-9.-]+/i', $report, $ids);
        $message = Message::query()->where('provider', 'email')->where('direction', 'out')->whereIn('provider_message_id', array_unique($ids[0]))->latest('id')->first();
        $why = preg_match('/^Diagnostic-Code:\s*(?:smtp;)?\s*(.+(?:\R[ \t].+)*)/mi', $report, $found) ? preg_replace('/\s+/', ' ', trim($found[1])) : 'The address may be wrong.';

        $message?->update(['status' => 'failed', 'error' => Str::limit("The email came back. {$why}", 480)]);
    }

    /** @return array<int, string> The mails this one answers, by their id. */
    private function answers(MessageInterface $head): array
    {
        $ids = '';
        foreach (['In-Reply-To', 'References'] as $name) {
            $ids .= ' '.$head->header($name)?->getRawValue();
        }
        preg_match_all('/[^\s<>,;"]+@[^\s<>,;"]+/', $ids, $found);

        return array_slice(array_values(array_unique($found[0])), -20);
    }

    private function open(FolderInterface $inbox, MessageInterface $head): MessageInterface
    {
        return $inbox->messages()->withHeaders()->withBody()->leaveUnread()->findOrFail($head->uid());
    }

    /** @return array<int, array<string, mixed>> */
    private function filesIn(MessageInterface $mail): array
    {
        $kept = [];
        foreach ($mail->attachments() as $file) {
            $bytes = $this->isFile($file) ? $file->contents() : '';
            $isLogo = $file->contentId() !== null && str_starts_with($file->contentType(), 'image/') && strlen($bytes) < self::LOGO_BYTES;
            if ($bytes !== '' && ! $isLogo && count($kept) < self::MAX_FILES) {
                $kept[] = $this->files->keep($bytes, 'messages/email', $file->filename());
            }
        }

        return $kept;
    }

    private function isFile(Attachment $file): bool
    {
        return ! in_array(strtolower($file->contentType()), self::NOT_FILES, true);
    }

    /** When the traveller wrote it, as long as their clock makes sense. */
    private function writtenAt(MessageInterface $head): CarbonInterface
    {
        $date = $head->date();

        return $date !== null && $date->isPast() && $date->gt(now()->subDays(14)) ? $date : now();
    }

    private function nameOf(Integration $integration): string
    {
        return mb_strtolower($this->account->mailboxUser($integration).' '.$integration->credential('imap_host'));
    }

    /** Written on its own, so it never undoes a choice someone makes in Settings at the same moment. */
    private function remember(Integration $integration, array $what): void
    {
        $place = $what + ($integration->config['mailbox'] ?? []);
        Integration::query()->whereKey($integration->id)->update(['config->mailbox' => $place]);
        $integration->setAttribute('config', ['mailbox' => $place] + $integration->config);
        $integration->syncOriginalAttribute('config');
    }
}
