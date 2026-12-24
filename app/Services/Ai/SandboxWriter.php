<?php

namespace App\Services\Ai;

use App\Models\Conversation;
use App\Models\Lead;
use App\Models\PriceItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Writes without a language model, from simple rules. It answers until the
 * agency connects an AI provider, and it makes tests repeatable.
 */
class SandboxWriter
{
    /**
     * @param  Collection<int, PriceItem>  $prices
     * @param  array<int, string>  $slots
     */
    public function reply(Lead $lead, string $incoming, array $details, Collection $prices, array $slots, bool $isFirst): Reply
    {
        $lower = mb_strtolower($incoming);
        $name = $lead->firstName();
        $hello = $isFirst && ! str_starts_with($name, '+') ? "Hi {$name}, thank you for writing to ".agency()->name.'. ' : '';

        if (preg_match('/\b(refund|cancel(?:led|lation)?|complain(?:t)?|angry|worst|fraud|cheat|legal|police|accident|hospital|emergency)\b/u', $lower)) {
            return new Reply("I am sorry about this, {$name}. I am passing your message to our consultant now and they will answer you shortly.", true, 'The traveller has a complaint, a cancellation or an urgent problem', $details);
        }
        if (preg_match('/\b(discount|best price|kam karo|cheaper|lower price|reduce)\b/u', $lower)) {
            return new Reply("I understand, {$name}. Let me check with our consultant what we can do on the price and come back to you today.", true, 'The traveller asks for a lower price', $details);
        }
        if (preg_match('/\b(call me|call karo|speak to|talk to|phone call)\b/u', $lower) || $slots !== []) {
            $offer = $slots === [] ? 'Tell me a good time and we will call you.' : 'We can call you for free. These times are open: '.implode(', ', $slots).'. Which one suits you?';

            return new Reply(trim($hello.$offer.$this->ask($lead)), false, null, $details);
        }

        $price = $prices->first();
        if ($lead->missingDetails() === [] && $price !== null) {
            $amount = agency()->money($price->price);

            return new Reply("{$hello}I have everything I need now. {$price->name} is {$amount} per person. I will send you the full day by day plan next.", false, null, $details);
        }
        if ($lead->missingDetails() === []) {
            return new Reply("{$hello}I have everything I need now. Our consultant will confirm the price and send you the full day by day plan.", false, null, $details);
        }

        $place = $lead->destination ? "{$lead->destination} is a lovely choice. " : '';

        return new Reply(trim($hello.$place.trim($this->ask($lead))), false, null, $details);
    }

    /** @return array{summary: string, mood: string, intent: string, objection: string, next_step: string} */
    public function summarise(Lead $lead, Conversation $conversation): array
    {
        $incoming = $conversation->messages()->where('direction', 'in')->latest('id')->limit(8)->pluck('body')->filter()->implode(' ');
        $lower = mb_strtolower($incoming);
        $people = $lead->adults ? $lead->adults.' adult'.($lead->adults > 1 ? 's' : '').($lead->children ? " and {$lead->children} children" : '') : 'an unknown group';
        $when = $lead->travel_date ? ' around '.$lead->travel_date->format('j M Y') : '';

        $objection = match (true) {
            (bool) preg_match('/discount|cheaper|expensive|costly|price|mehenga/u', $lower) => 'The price',
            (bool) preg_match('/visa|passport|permit/u', $lower) => 'Papers and permits',
            (bool) preg_match('/weather|rain|snow|safe/u', $lower) => 'Weather or safety',
            default => '',
        };

        return [
            'summary' => "{$lead->firstName()} is asking about ".($lead->destination ?: 'a trip')." for {$people}{$when}. Status is ".mb_strtolower($lead->status->label()).'.',
            'mood' => $objection === 'The price' ? 'Interested but price sensitive' : 'Interested',
            'intent' => $lead->destination ? "Wants a plan for {$lead->destination}" : 'Not clear yet',
            'objection' => $objection,
            'next_step' => $lead->missingDetails() === [] ? 'Send the itinerary with a price.' : 'Ask for '.Str::of(implode(', ', $lead->missingDetails())).'.',
        ];
    }

    private function ask(Lead $lead): string
    {
        $missing = array_values($lead->missingDetails());
        if ($missing === []) {
            return '';
        }
        $last = array_pop($missing);

        return ' May I know your '.($missing ? implode(', ', $missing)." and {$last}" : $last).'? Then I can send you a plan.';
    }
}
