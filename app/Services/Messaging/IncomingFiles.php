<?php

namespace App\Services\Messaging;

use App\Models\Message;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Photos, papers and voice notes that travellers send. The message is in the
 * inbox at once, and its files follow a moment later.
 */
class IncomingFiles
{
    /** What we call a file without a name, by the kind the channel gives it. */
    private const NAMES = ['image' => 'Photo', 'sticker' => 'Sticker', 'video' => 'Video', 'audio' => 'Voice note', 'document' => 'Document', 'file' => 'File'];

    private const EXTENSIONS = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'application/pdf' => 'pdf', 'video/mp4' => 'mp4', 'video/3gpp' => '3gp', 'audio/ogg' => 'ogg',
        'application/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'audio/aac' => 'aac', 'audio/amr' => 'amr', 'text/plain' => 'txt',
    ];

    public function __construct(private readonly ChannelManager $channels) {}

    /**
     * A file that still has to be fetched, as it is kept with the message.
     *
     * @param  array{id?: string, url?: string}  $source
     */
    public static function waiting(string $kind, array $source, ?string $name = null, ?string $mime = null): array
    {
        return ['name' => self::cleanName($name) ?? self::NAMES[$kind] ?? 'File', 'mime' => $mime === null ? null : trim(Str::before($mime, ';')), 'source' => $source];
    }

    /** A file we already hold, from an email. */
    public function keep(string $bytes, string $folder, ?string $name): array
    {
        $temp = tempnam(sys_get_temp_dir(), 'in');
        try {
            file_put_contents($temp, $bytes);

            return $this->store($temp, $folder, self::cleanName($name) ?? 'File');
        } finally {
            @unlink($temp);
        }
    }

    /**
     * Fetch what is still missing. A file that can never be loaded is marked,
     * so nobody waits for it.
     *
     * @throws SendFailed when it is worth trying again
     */
    public function collect(Message $message, bool $isLastTry = false): void
    {
        $integration = $this->channels->integration($message->conversation->channel);
        $gateway = $integration?->isLinked() ? $this->channels->liveGateway($integration->provider) : null;
        $retry = null;

        $files = $message->attachments;
        foreach ($files as $i => $file) {
            if (! isset($file['source'])) {
                continue;
            }
            $temp = tempnam(sys_get_temp_dir(), 'in');
            try {
                if (! $gateway instanceof FetchesFiles) {
                    throw new SendFailed('The channel is not connected any more.');
                }
                $gateway->fetch($file['source'], $integration, $temp);
                $files[$i] = $this->store($temp, "messages/{$message->conversation_id}", $file['name']);
            } catch (SendFailed $e) {
                if ($e->canRetry && ! $isLastTry) {
                    $retry = $e;
                } else {
                    $files[$i] = ['name' => $file['name'], 'mime' => $file['mime'], 'problem' => $e->getMessage()];
                }
            } finally {
                @unlink($temp);
            }
        }
        $message->update(['attachments' => $files]);

        if ($retry !== null) {
            throw $retry;
        }
    }

    /** The type is read from the file itself, not taken from the sender. */
    private function store(string $temp, string $folder, string $name): array
    {
        $file = new File($temp);
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $extension = self::EXTENSIONS[$mime] ?? (preg_replace('/[^a-z0-9]/', '', strtolower(pathinfo($name, PATHINFO_EXTENSION))) ?: 'bin');
        $path = Storage::disk(config('travelsetu.private_disk'))->putFileAs('agencies/'.agency()->id."/{$folder}", $file, Str::uuid().'.'.$extension);

        return ['name' => pathinfo($name, PATHINFO_EXTENSION) === '' ? "{$name}.{$extension}" : $name, 'mime' => $mime, 'size' => $file->getSize(), 'path' => $path];
    }

    private static function cleanName(?string $name): ?string
    {
        $clean = trim((string) preg_replace('/[^\p{L}\p{N}\s._()-]/u', '', (string) $name));

        return $clean === '' ? null : mb_substr($clean, -180);
    }
}
