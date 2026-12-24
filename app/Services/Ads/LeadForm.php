<?php

namespace App\Services\Ads;

use App\Models\Campaign;

/** What an ad asks people, and the page it opens when it has no form of its own. */
class LeadForm
{
    /** Already typed for the traveller when an ad opens a chat. */
    public const FIRST_MESSAGE = 'Hi, I saw your ad. Can you share the price?';

    /**
     * The question as we ask it, and what the platforms call it. Meta fills in
     * its own kinds from the person's profile, the rest is typed. Google has a
     * fixed list.
     */
    public const QUESTIONS = [
        'name' => ['label' => 'Your name', 'meta' => 'FULL_NAME', 'google' => 'FULL_NAME'],
        'phone' => ['label' => 'Phone number', 'meta' => 'PHONE', 'google' => 'PHONE_NUMBER'],
        'email' => ['label' => 'Email', 'meta' => 'EMAIL', 'google' => 'EMAIL'],
        'city' => ['label' => 'City', 'meta' => 'CITY', 'google' => 'CITY'],
        'travel_date' => ['label' => 'When do you want to travel?', 'meta' => 'CUSTOM', 'google' => 'DEPARTURE_DATE'],
        'people' => ['label' => 'How many people are going?', 'meta' => 'CUSTOM', 'google' => 'NUMBER_OF_TRAVELERS'],
        'budget' => ['label' => 'What is your budget for each person?', 'meta' => 'CUSTOM', 'google' => 'TRAVEL_BUDGET'],
    ];

    /** Without these nobody can answer the lead. */
    public const ALWAYS = ['name', 'phone'];

    /** @return array<int, array{key: string, label: string, meta: string, google: string}> */
    public static function questions(Campaign $campaign): array
    {
        $asked = [...self::ALWAYS, ...($campaign->creative['ask'] ?? [])];

        return collect(self::QUESTIONS)->only($asked)->map(fn (array $question, string $key) => ['key' => $key] + $question)->values()->all();
    }

    /** Our enquiry page. It remembers which campaign brought the visitor. */
    public static function page(Campaign $campaign): string
    {
        return route('public.enquiry', ['key' => agency()->form_key, 'c' => $campaign->id]);
    }
}
