<?php

namespace App\Services\Account;

use App\Enums\Channel;
use App\Exceptions\UserFacing;
use App\Models\BankAccount;
use App\Models\BusinessDocument;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\ShareEvent;
use App\Models\User;
use App\Services\Activity;
use App\Services\Messaging\Outbox;
use App\Support\Phone;
use App\Support\Qr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Sends the agency's own details to people: the digital card, business papers
 * or bank details. Everything goes through the inbox, so there is a record of
 * who got what.
 */
class Sharing
{
    public function __construct(private readonly Outbox $outbox, private readonly DigitalCard $card) {}

    /** @return array{subject: string, body: string, files: array<int, array<string, mixed>>, about: array{0: string, 1: array<int, int>}} */
    public function cardParcel(string $note, bool $asQr): array
    {
        $files = [];
        if ($asQr) {
            $path = 'agencies/'.agency()->id.'/card/qr-'.Str::uuid().'.png';
            Storage::disk(config('travelsetu.private_disk'))->put($path, $png = Qr::png($this->card->url()));
            $files[] = ['name' => 'QR code '.agency()->name.'.png', 'path' => $path, 'mime' => 'image/png', 'size' => strlen($png)];
        }

        return ['subject' => 'About '.agency()->name, 'body' => "{$note}\n{$this->card->url()}", 'files' => $files, 'about' => ['card', []]];
    }

    /** @param Collection<int, BusinessDocument> $documents */
    public function documentParcel(string $note, Collection $documents): array
    {
        return [
            'subject' => 'Documents from '.agency()->name, 'body' => $note,
            'files' => $documents->map(fn (BusinessDocument $d) => ['name' => $d->fileName(), 'path' => $d->path, 'mime' => $d->mime, 'size' => $d->size])->all(),
            'about' => ['document', $documents->modelKeys()],
        ];
    }

    public function bankParcel(string $note, BankAccount $bank): array
    {
        return ['subject' => 'Bank details of '.agency()->name, 'body' => "{$note}\n\n{$bank->asText()}\n\nPlease call us on ".(agency()->support_phone ?: 'our known number').' to confirm these details before you pay.', 'files' => [], 'about' => ['bank', [$bank->id]]];
    }

    /**
     * @param  array<int, Lead|Customer>  $people
     * @param  ?array{channel: string, address: string, name?: ?string}  $outsider  someone who is not in TravelSetu yet
     * @return array{sent: int, problems: array<int, string>}
     */
    public function send(array $parcel, array $people, ?array $outsider, User $by): array
    {
        $options = ['subject' => $parcel['subject'], 'attachments' => $parcel['files'], 'starts_ladder' => false];
        $sent = 0;
        $problems = [];

        foreach ($people as $person) {
            [$message, $reason] = $this->outbox->reach($person, "Hi {$person->firstName()}, ".Str::lcfirst($parcel['body']), $options, 'user', $by);
            $message === null ? $problems[] = "{$person->name}: {$reason}" : $sent++;
        }
        if ($outsider !== null) {
            $this->outbox->send($this->conversationWith($outsider), $parcel['body'], 'user', $by, $options);
            $sent++;
        }

        [$subject, $ids] = $parcel['about'];
        for ($i = 0; $i < $sent; $i++) {
            foreach ($ids ?: [null] as $id) {
                ShareEvent::query()->create(['subject' => $subject, 'subject_id' => $id, 'kind' => 'sent']);
            }
        }
        if ($sent > 0) {
            Activity::log("{$subject}.sent", "{$by->name} sent ".['card' => 'the digital card', 'document' => 'business documents', 'bank' => 'the bank details'][$subject]." to {$sent} ".Str::plural('person', $sent).'.', properties: ['ids' => $ids]);
        }

        return ['sent' => $sent, 'problems' => $problems];
    }

    private function conversationWith(array $outsider): Conversation
    {
        $channel = Channel::from($outsider['channel']);
        $address = $channel === Channel::Email ? mb_strtolower(trim($outsider['address'])) : Phone::normalise($outsider['address']);
        if ($address === null) {
            throw new UserFacing('Type the number with its country code.');
        }

        return Conversation::query()->firstOrCreate(['channel' => $channel, 'external_id' => $address], ['contact_name' => trim((string) ($outsider['name'] ?? '')) ?: $outsider['address']]);
    }
}
