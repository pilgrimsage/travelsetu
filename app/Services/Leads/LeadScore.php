<?php

namespace App\Services\Leads;

use App\Models\Lead;

/**
 * How ready a lead is to buy, from 0 to 100. Weights are in
 * config/travelsetu.php under lead_score.
 */
class LeadScore
{
    /** @return array{0: int, 1: string} score and temperature */
    public function rate(Lead $lead): array
    {
        $score = array_sum(array_column(array_filter($this->parts($lead), fn ($part) => $part['met']), 'points'));
        $rules = config('travelsetu.lead_score');

        return [$score, match (true) {
            $score >= $rules['hot'] => 'hot',
            $score >= $rules['warm'] => 'warm',
            default => 'cold',
        }];
    }

    /** @return array<int, array{label: string, points: int, met: bool}> */
    public function parts(Lead $lead): array
    {
        $rules = config('travelsetu.lead_score');
        $minutes = $lead->first_replied_at && $lead->created_at ? $lead->firstReplyMinutes() : null;

        return [
            ['label' => 'Budget known', 'points' => $rules['budget'], 'met' => (bool) $lead->budget_per_person],
            ['label' => 'Travel date known', 'points' => $rules['travel_date'], 'met' => $lead->travel_date !== null],
            ['label' => 'Group size known', 'points' => $rules['group_size'], 'met' => (bool) $lead->adults],
            ['label' => 'Hotel category known', 'points' => $rules['hotel_category'], 'met' => filled($lead->hotel_category)],
            ['label' => 'Phone number given', 'points' => $rules['phone'], 'met' => filled($lead->phone)],
            ['label' => 'Replied within 2 hours', 'points' => $rules['fast_reply'], 'met' => $minutes !== null && $minutes <= $rules['fast_reply_minutes']],
            ['label' => 'Profile complete', 'points' => $rules['complete'], 'met' => $lead->missingDetails() === []],
        ];
    }
}
