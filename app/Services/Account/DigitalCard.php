<?php

namespace App\Services\Account;

use App\Models\BusinessDocument;
use App\Models\ShareEvent;
use App\Support\Images;
use App\Support\Phone;
use Illuminate\Validation\ValidationException;

/**
 * One public page that shows a traveller who the agency is: links, office and
 * registration numbers. It never shows prices or packages.
 */
class DigitalCard
{
    /** The kinds of link an agency can show, with their names. */
    public const KINDS = [
        'website' => 'Website', 'whatsapp' => 'WhatsApp', 'phone' => 'Phone', 'email' => 'Email', 'instagram' => 'Instagram', 'facebook' => 'Facebook',
        'google' => 'Google reviews', 'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'x' => 'X', 'pinterest' => 'Pinterest', 'other' => 'Link',
    ];

    public const MAX_LINKS = 12;

    public function url(): string
    {
        return route('public.card', agency()->slug);
    }

    /** The chat link travellers get on every page, or null when there is no number. */
    public function whatsapp(): ?string
    {
        $link = collect($this->shown($this->settings()['links']))->firstWhere('key', 'whatsapp');
        $number = Phone::normalise($link['url'] ?? agency()->support_phone);

        return $number ? "https://wa.me/{$number}" : null;
    }

    /** What the owner edits. */
    public function settings(): array
    {
        $card = agency()->card ?? [];

        return ['owner_name' => $card['owner_name'] ?? agency()->owner?->name, 'show_documents' => $card['show_documents'] ?? false, 'links' => array_values($card['links'] ?? [])];
    }

    /** What a visitor sees. */
    public function present(): array
    {
        $agency = agency();
        $card = $this->settings();

        return [
            'name' => $agency->name, 'tagline' => $agency->tagline, 'logo' => Images::url($agency->logo_path), 'owner_name' => $card['owner_name'], 'place' => implode(', ', array_filter([$agency->city, $agency->state])),
            'links' => array_values(array_map(fn (array $link) => ['key' => $link['key'], 'label' => $link['label'] ?? self::KINDS[$link['key']], 'text' => preg_replace('~^https?://(www\.)?|/$~', '', $link['url']), 'href' => $this->href($link)], $this->shown($card['links']))),
            'facts' => array_filter(['GST number' => $agency->gstin, 'IATO membership' => $agency->iato, 'IATA code' => $agency->iata, 'TAAI membership' => $agency->taai, 'Udyam registration' => $agency->udyam, 'Office' => implode(', ', $agency->addressLines())]),
            'documents' => $card['show_documents'] ? BusinessDocument::query()->where('is_shared', true)->orderBy('name')->get()->map(fn (BusinessDocument $d) => ['name' => $d->name, 'url' => route('public.document', $d->share_token)])->all() : [],
        ];
    }

    /**
     * Tidy the links a person typed. Only web addresses, phone numbers and
     * emails are kept, so a link can never run code on the page.
     *
     * @param  array<int, array{key: string, url: string, on: bool, label?: ?string}>  $links
     */
    public function clean(array $links): array
    {
        return array_map(function (array $link, int $i) {
            $url = trim($link['url']);
            $clean = match ($link['key']) {
                'whatsapp', 'phone' => ($digits = Phone::normalise($url)) ? '+'.$digits : null,
                'email' => filter_var($url, FILTER_VALIDATE_EMAIL) ?: null,
                default => filter_var($full = preg_match('~^https?://~i', $url) ? $url : "https://{$url}", FILTER_VALIDATE_URL) && str_contains((string) parse_url($full, PHP_URL_HOST), '.') ? $full : null,
            };
            if ($clean === null) {
                throw ValidationException::withMessages(["links.{$i}.url" => match ($link['key']) {
                    'whatsapp', 'phone' => 'Type the number with its country code.', 'email' => 'This is not an email address.', default => 'This is not a web address.'
                }]);
            }

            return array_filter(['key' => $link['key'], 'url' => $clean, 'on' => (bool) $link['on'], 'label' => trim((string) ($link['label'] ?? '')) ?: null], fn ($value) => $value !== null);
        }, $links, array_keys($links));
    }

    /** A contact file that every phone can open. */
    public function contactFile(): string
    {
        $agency = agency();
        $card = $this->settings();
        $links = $this->shown($card['links']);
        $mobile = collect($links)->firstWhere('key', 'whatsapp')['url'] ?? null;
        $safe = fn (?string $value) => preg_replace('/([\\\\,;])/', '\\\\$1', str_replace(["\r", "\n"], ' ', (string) $value));

        $lines = [
            'BEGIN:VCARD', 'VERSION:3.0', 'FN:'.$safe($agency->name), 'N:;'.$safe($card['owner_name'] ?? $agency->name).';;;', 'ORG:'.$safe($agency->name), 'TITLE:Travel agency',
            $agency->support_phone ? 'TEL;TYPE=WORK,VOICE:'.$safe($agency->support_phone) : null,
            $mobile ? 'TEL;TYPE=CELL:'.$safe($mobile) : null,
            $agency->support_email ? 'EMAIL;TYPE=WORK:'.$safe($agency->support_email) : null,
            'ADR;TYPE=WORK:;;'.implode(';', array_map($safe, [$agency->address_line, $agency->city, $agency->state, $agency->postal_code, $agency->country])),
            $agency->tagline ? 'NOTE:'.$safe($agency->tagline) : null,
            'URL:'.$this->url(),
            ...array_map(fn (array $link) => 'URL:'.$link['url'], array_filter($links, fn (array $link) => str_starts_with($link['url'], 'http'))),
            'END:VCARD',
        ];

        return implode("\r\n", array_filter($lines))."\r\n";
    }

    public function note(string $kind, ?string $detail = null): void
    {
        ShareEvent::query()->create(['subject' => 'card', 'kind' => $kind, 'detail' => $detail]);
    }

    public function numbers(): array
    {
        $rows = ShareEvent::query()->where('subject', 'card')->groupBy('kind')->selectRaw('kind, count(*) as n, max(created_at) as last')->get()->keyBy('kind');
        $clicks = ShareEvent::query()->where('subject', 'card')->where('kind', 'link')->groupBy('detail')->selectRaw('detail, count(*) as n')->orderByDesc('n')->limit(5)->pluck('n', 'detail');

        return [
            'sent' => (int) ($rows['sent']->n ?? 0), 'opened' => (int) ($rows['view']->n ?? 0), 'saved' => (int) ($rows['save']->n ?? 0), 'opened_at' => $rows['view']->last ?? null,
            'clicks' => $clicks->map(fn ($n, $key) => ['label' => self::KINDS[$key] ?? $key, 'count' => (int) $n])->values()->all(),
        ];
    }

    private function shown(array $links): array
    {
        return array_values(array_filter($links, fn (array $link) => ($link['on'] ?? false) && filled($link['url'] ?? null) && isset(self::KINDS[$link['key'] ?? ''])));
    }

    private function href(array $link): string
    {
        return match ($link['key']) {
            'whatsapp' => 'https://wa.me/'.preg_replace('/\D/', '', $link['url']), 'phone' => 'tel:'.preg_replace('/[^\d+]/', '', $link['url']), 'email' => 'mailto:'.$link['url'], default => $link['url'],
        };
    }
}
