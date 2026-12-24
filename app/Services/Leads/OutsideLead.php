<?php

namespace App\Services\Leads;

use App\Enums\Channel;
use App\Models\Campaign;
use App\Models\Lead;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A lead that another service sends to the agency's own address: a listing
 * site, a form on their website, or an ad platform we have no link to. Each of
 * them has its own names for the same things, so we read what we know and keep
 * the rest as notes.
 */
class OutsideLead
{
    /** What only a program wants to know. It does not belong in the notes. */
    private const NOISE = '/^(id|.*_id|gclid|fbclid|token|key|secret|created_?at|updated_?at|timestamp|utm_.*|ip|ip_address|user_agent)$/i';

    public function __construct(private readonly LeadFields $fields, private readonly FormEnquiry $enquiries) {}

    /** @param array<string, mixed> $sent */
    public function receive(array $sent): Lead
    {
        $raw = $other = [];
        foreach (array_slice(Arr::dot($sent), 0, 60) as $name => $value) {
            if (! is_scalar($value) || blank($value)) {
                continue;
            }
            // "customer.phone_number" is about the phone number.
            $label = str_replace('_', ' ', Str::afterLast((string) $name, '.'));
            $field = $this->fields->named($label);
            $field && ! isset($raw[$field]) ? $raw[$field] = (string) $value : $other[$label] = Str::limit((string) $value, 300);
        }
        [$data, $problems] = $this->fields->clean($raw);
        if (! isset($data['phone']) && ! isset($data['email'])) {
            throw ValidationException::withMessages(['phone' => 'Send a phone number or an email with the lead.']);
        }

        $notes = collect($other + Arr::only($raw, array_keys($problems)))->reject(fn ($value, string $label) => preg_match(self::NOISE, str_replace(' ', '_', $label)) === 1)
            ->map(fn ($value, string $label) => Str::ucfirst($label).": {$value}")->prepend($data['notes'] ?? null)->prepend(isset($data['city']) ? "From {$data['city']}." : null)->filter()->implode("\n");
        $source = $data['source'] ?? 'Another service';
        $campaign = Campaign::query()->whereRaw('lower(name) = lower(?)', [$source])->first();

        return $this->enquiries->receive(array_filter([
            'name' => $data['name'] ?? $data['phone'] ?? $data['email'], 'channel' => isset($raw['channel']) ? $this->fields->channel($raw['channel']) : Channel::Website, 'source' => $source, 'requests' => Str::limit($notes, 2000) ?: null,
        ]) + Arr::except($data, ['city', 'notes']), $campaign, form: $source);
    }
}
