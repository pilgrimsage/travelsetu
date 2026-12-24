<?php

namespace App\Services\Messaging\Email;

use App\Models\Integration;
use App\Services\Messaging\SendFailed;
use App\Support\PublicHost;
use DirectoryTree\ImapEngine\Exceptions\Exception as MailboxException;
use DirectoryTree\ImapEngine\FolderInterface;
use DirectoryTree\ImapEngine\Mailbox;
use DirectoryTree\ImapEngine\MailboxInterface;
use ErrorException;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Throwable;

/**
 * Opens the agency's own mail account: the SMTP server that sends and, when it
 * is filled in, the IMAP mailbox that receives. A password only ever travels
 * over an encrypted line.
 */
class MailAccount
{
    private const TIMEOUT = 15;

    /** On these ports the line is encrypted from the start. The others switch over with STARTTLS. */
    private const TLS_FROM_THE_START = [465, 2465];

    public function sender(Integration $integration): EsmtpTransport
    {
        $host = (string) $integration->credential('smtp_host');
        $port = (int) $integration->credential('smtp_port') ?: 587;

        $transport = new EsmtpTransport(PublicHost::address($host), $port, in_array($port, self::TLS_FROM_THE_START, true));
        $transport->setUsername((string) $integration->credential('smtp_username'));
        $transport->setPassword((string) $integration->credential('smtp_password'));
        $transport->setRequireTls(! $this->isAtHome());
        $transport->getStream()->setTimeout(self::TIMEOUT)->setStreamOptions(['ssl' => $this->certificate($host)]);

        return $transport;
    }

    /**
     * Sign in and open the inbox. Null when the agency only sends from here.
     *
     * @throws SendFailed
     */
    public function inbox(Integration $integration): ?FolderInterface
    {
        try {
            return $this->mailbox($integration)?->inbox();
        } catch (MailboxException|ErrorException $e) {
            throw $this->explain($e, 'mailbox');
        }
    }

    protected function mailbox(Integration $integration): ?MailboxInterface
    {
        $host = (string) $integration->credential('imap_host');
        if ($host === '') {
            return null;
        }
        $port = (int) $integration->credential('imap_port') ?: 993;

        return new Mailbox([
            'host' => PublicHost::address($host), 'port' => $port, 'encryption' => $port === 143 ? 'starttls' : 'ssl', 'tls' => $this->certificate($host),
            'username' => $this->mailboxUser($integration), 'password' => $integration->credential('imap_password') ?: $integration->credential('smtp_password'), 'timeout' => self::TIMEOUT,
        ]);
    }

    public function mailboxUser(Integration $integration): string
    {
        return (string) ($integration->credential('imap_username') ?: $integration->credential('smtp_username'));
    }

    /** What went wrong, in words that help the person who typed the keys. */
    public function explain(Throwable $e, string $server): SendFailed
    {
        $text = $e->getMessage();

        return new SendFailed(match (true) {
            (bool) preg_match('/authenticat|invalid credentials|login fail|535|username and password/i', $text) => "The {$server} does not accept this username and password. Gmail and Zoho need an app password here, not your normal one.",
            (bool) preg_match('/timed out|refused|unreachable|no route/i', $text) => "The {$server} does not answer. Check the host and the port.",
            // PHP gives no reason, only "()", when the other side does not speak TLS or shows a wrong certificate.
            (bool) preg_match('/certificate|ssl operation|crypto|tls required|starttls|tls encryption|\(\)$/i', $text) => "The {$server} has no safe line on this port. Check the host and the port with your mail provider.",
            (bool) preg_match('/could not be established|unable to connect|connection to/i', $text) => "The {$server} does not answer. Check the host and the port.",
            default => "The {$server} could not be used: ".Str::limit($text, 200),
        });
    }

    /** The name on the certificate must be the name the agency typed, although we connect by number. */
    private function certificate(string $host): array
    {
        return ['peer_name' => $host] + ($this->isAtHome() ? ['verify_peer' => false, 'verify_peer_name' => false] : []);
    }

    /** A developer's own mail server, without a real certificate. */
    private function isAtHome(): bool
    {
        return (bool) config('travelsetu.allow_private_hosts');
    }
}
