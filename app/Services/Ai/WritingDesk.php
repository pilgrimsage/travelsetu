<?php

namespace App\Services\Ai;

use App\Ai\Agents\Copywriter;
use App\Exceptions\UserFacing;
use App\Models\Review;

/**
 * Short texts written on request: review replies, after-sales notes, ad copy.
 * A person always reads them before they are used.
 */
class WritingDesk
{
    public function __construct(private readonly AiRunner $ai) {}

    public function reviewReply(Review $review): string
    {
        $name = explode(' ', (string) $review->customer?->name)[0] ?: 'there';
        $trip = $review->trip?->title ?? 'your trip';

        $fallback = $review->rating >= 4
            ? "Thank you {$name}! We loved planning {$trip} for you. See you on the next one."
            : "Thank you for telling us, {$name}. We are sorry that {$trip} did not go the way we planned. Our team will call you to make it right.";

        return $this->write("Write a public reply, at most 50 words, to this review from {$name} about {$trip}. Rating: {$review->rating} of 5. Review: \"{$review->body}\"", 'review_reply', $fallback);
    }

    public function outreach(string $occasion, string $current): string
    {
        $ideas = [
            'just_back' => 'Welcome home, {name}! We hope {dest} was everything you wished for. What was your favourite moment?',
            'review_pending' => '{name}, two minutes of your time would mean a lot to us. Would you share how {dest} went?',
            'occasions' => 'Warm wishes on your {occasion}, {name}! When you are ready for the next trip, we are one message away.',
            'quiet_12' => 'Hi {name}, it has been a while since {dest}. Shall I send you two ideas for the next holidays?',
            'quiet_18' => '{name}, we still remember planning {dest} with you. Tell me one place on your list and I will plan it for you.',
        ];
        $fallback = $ideas[$occasion] ?? 'Hi {name}, thank you for travelling with us. Where would you like to go next?';

        return $this->write("Rewrite this message to a past traveller in at most 45 words. Occasion: {$occasion}. Keep the placeholders. Message: \"".($current ?: $fallback).'"', 'outreach', $fallback);
    }

    public function advert(array $brief): string
    {
        $place = $brief['destination'] ?? 'your next holiday';
        $fallback = "{$place}, planned for you by people who know it well. Tell us your dates and we will send a day by day plan with a clear price.";

        return $this->write("Write ad text of at most 40 words for a trip to {$place}. Audience: ".($brief['audience'] ?? 'families and couples').'. Goal: an enquiry on WhatsApp.', 'advert', $fallback);
    }

    /**
     * Words for an ad in Google search, short enough for Google.
     *
     * @return array{headlines: array<int, string>, texts: array<int, string>, keywords: array<int, string>}
     */
    public function searchAd(array $brief): array
    {
        $place = $brief['destination'] ?? null;
        $from = $brief['from'] ?? null;
        $spare = $place ? [
            'headlines' => ["{$place} tour packages", "Plan your {$place} trip", "Get a quote for {$place}", "{$place}, made for you", 'Tell us your dates', 'A day by day plan for you'],
            'keywords' => array_filter(["{$place} tour package", "{$place} trip", "{$place} holiday package", "{$place} travel agent", "{$place} package price", $from ? "{$place} tour from {$from}" : null]),
        ] : ['headlines' => ['Holidays made for you', 'Tell us your dates', 'Get a quote today', 'A day by day plan for you'], 'keywords' => ['holiday package', 'travel agent', 'tour package']];
        $spare['texts'] = ['Tell us your dates and get a day by day plan with a clear price.', 'Hotels, transfers and sights in one plan. Ask for your quote today.'];

        $answer = $this->write('Write an ad for Google search for a trip'.($place ? " to {$place}" : '').'. Audience: '.($brief['audience'] ?? 'families and couples').'. Answer with lines only. '
            .'6 lines start with "H:" and hold a headline of at most 30 characters. 3 lines start with "T:" and hold a text of at most 90 characters. 8 lines start with "K:" and hold words people type into Google to find this trip.', 'advert', '');
        $lines = fn (string $letter, int $longest) => collect(explode("\n", $answer))->map(fn (string $line) => preg_match("/^\W*{$letter}:\s*(.+)$/u", trim($line), $m) ? trim($m[1], " \t\"'*") : null)
            ->filter(fn (?string $line) => filled($line) && mb_strlen($line) <= $longest);

        return collect(['headlines' => ['H', 30, 6], 'texts' => ['T', 90, 3], 'keywords' => ['K', 80, 10]])
            ->map(fn (array $kind, string $name) => $lines($kind[0], $kind[1])->concat(array_filter($spare[$name], fn (string $line) => mb_strlen($line) <= $kind[1]))->unique(fn (string $line) => mb_strtolower($line))->take($kind[2])->values()->all())->all();
    }

    private function write(string $prompt, string $purpose, string $fallback): string
    {
        if ($this->ai->skipped('chat')) {
            throw new UserFacing('AI writing is switched off in AI and costs.');
        }
        if (! $this->ai->isLive('chat')) {
            return $fallback;
        }

        try {
            $agent = new Copywriter(agency()->name, (string) agency()->setting('ai.tone'));

            return trim($this->ai->run('chat', $agent, $prompt, $purpose)->text) ?: $fallback;
        } catch (AiUnavailable) {
            return $fallback;
        }
    }
}
