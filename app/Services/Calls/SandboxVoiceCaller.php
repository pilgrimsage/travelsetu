<?php

namespace App\Services\Calls;

use App\Models\Call;

/**
 * Writes the call a voice agent would have had, from what the lead has told us.
 * Nobody is phoned. The same lead always gives the same call.
 */
class SandboxVoiceCaller implements VoiceCaller
{
    public function place(Call $call): array
    {
        $lead = $call->lead;
        $name = $lead?->firstName() ?? $call->customer?->firstName() ?? 'there';
        $place = $lead?->destination ?? 'your trip';
        $aim = $call->next_step ?: 'help you plan the trip';

        // One call in four is not answered, chosen by the lead so that it can be repeated.
        if (($call->lead_id + $call->id) % 4 === 3) {
            return ['outcome' => 'no_answer', 'interest' => 'cold', 'duration_seconds' => 0, 'brief' => "{$name} did not answer.", 'consent_given' => null, 'transcript' => [], 'next_step' => 'Try again tomorrow'];
        }

        $missing = array_values($lead?->missingDetails() ?? []);
        $asks = $missing === [] ? 'the price' : $missing[0];
        $transcript = [
            ['who' => 'ai', 'at' => 0, 'text' => "Hello {$name}, this is ".agency()->name.'. '.agency()->setting('calls.consent_line')],
            ['who' => 'customer', 'at' => 7, 'text' => 'Yes, go on.'],
            ['who' => 'ai', 'at' => 10, 'text' => "Thank you. I am calling about {$place}, to {$this->lower($aim)}. Is this a good time?"],
            ['who' => 'customer', 'at' => 19, 'text' => 'Yes, but I want to understand '.$this->lower($asks).' first.'],
            ['who' => 'ai', 'at' => 27, 'text' => 'Of course. I will send it on WhatsApp today, with the hotels and what is included.'],
            ['who' => 'customer', 'at' => 38, 'text' => 'Good. Please send it by evening, I will check with my family.'],
            ['who' => 'ai', 'at' => 46, 'text' => 'It will be with you by 6 PM. One of our team will call you tomorrow to answer your questions.'],
            ['who' => 'customer', 'at' => 57, 'text' => 'Fine, thank you.'],
        ];

        return [
            'outcome' => 'connected', 'interest' => $lead?->temperature === 'hot' ? 'hot' : 'warm', 'duration_seconds' => 64, 'consent_given' => true, 'accuracy' => 92,
            'mood' => 'Interested, wants details', 'intent' => "Wants to go to {$place}".($lead?->travel_date ? ' in '.$lead->travel_date->format('F') : ''),
            'budget_note' => $lead?->budget_per_person ? agency()->money($lead->budget_per_person).' per person' : null,
            'objection' => 'Wants to understand '.$this->lower($asks).' before deciding', 'brief' => "{$name} is interested in {$place} and will decide with the family. Asked for ".$this->lower($asks).' in writing.',
            'promise' => 'Send the details on WhatsApp by 6 PM', 'next_step' => 'Call back to answer questions', 'next_step_at' => now()->addDay(),
            'collected' => array_values(array_filter([$lead?->destination ? 'Destination' : null, $lead?->travel_date ? 'Travel date' : null, $lead?->adults ? 'Group size' : null])),
            'missing' => array_map(ucfirst(...), $missing), 'highlights' => [['at' => 7, 'text' => 'Agreed to the recording'], ['at' => 19, 'text' => 'Asked about '.$this->lower($asks)], ['at' => 38, 'text' => 'Will decide with family']],
            'transcript' => $transcript,
        ];
    }

    private function lower(string $text): string
    {
        return mb_strtolower(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }
}
