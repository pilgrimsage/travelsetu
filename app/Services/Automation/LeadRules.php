<?php

namespace App\Services\Automation;

use App\Exceptions\UserFacing;
use App\Models\Automation;
use App\Models\Lead;
use App\Models\User;
use App\Services\Leads\LeadDesk;
use App\Services\Leads\LeadTimeline;
use App\Services\Messaging\Outbox;
use App\Services\Notifications\Notices;
use Closure;
use Illuminate\Support\Str;
use Throwable;

/**
 * Carries out the agency's own rules about leads. Called when a lead comes in,
 * when the traveller writes, and when details are filled in. Each rule acts
 * once for a lead, and never for a lead whose automation is switched off.
 */
class LeadRules
{
    public function __construct(
        private readonly Automations $automations,
        private readonly LeadDesk $desk,
        private readonly LeadTimeline $timeline,
        private readonly Outbox $outbox,
        private readonly Notices $notices,
    ) {}

    /** @param ?string $said What the traveller wrote just now */
    public function look(Lead $lead, ?string $said = null): void
    {
        $text = implode("\n", array_filter([$said, $lead->requests, $lead->package_name, $lead->trip_type]));
        foreach (OwnRules::active('lead') as $rule) {
            if (! $lead->status->isOpen() || ! $lead->allowsAutomation($rule->key) || ! collect($rule->config['if'])->every(fn (array $condition) => $this->fits($condition, $lead, $text))) {
                continue;
            }
            try {
                $this->automations->once($rule->key, "lead:{$lead->id}", fn () => $this->act($rule, $lead), $lead);
            } catch (Throwable $e) {
                // A rule that breaks must not hold up the next one.
                report($e);
            }
        }
    }

    private function fits(array $condition, Lead $lead, string $text): bool
    {
        return match ($condition['is']) {
            // "honeymoon" also finds "honeymooners", but "honey" inside another word does not count.
            'says' => $this->any($condition['words'], fn (string $word) => preg_match('/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'/iu', $text) === 1),
            'place' => $this->any($condition['place'], fn (string $place) => $lead->destination !== null && mb_stripos($lead->destination, $place) !== false),
            'campaign' => $lead->campaign_id === (int) $condition['campaign'],
            'channel' => $lead->channel->value === $condition['channel'],
            'worth' => $lead->value() !== null && $lead->value() >= (float) $condition['amount'],
            'people' => $lead->people() >= (int) $condition['count'],
            'soon' => $lead->travel_date !== null && $lead->travel_date->betweenIncluded(agency()->today(), agency()->today()->addDays((int) $condition['days'])),
            default => false,
        };
    }

    private function any(string $list, Closure $test): bool
    {
        return collect(array_map(trim(...), explode(',', $list)))->filter()->contains($test);
    }

    /** @return string What was done, for the history of the rule */
    private function act(Automation $rule, Lead $lead): string
    {
        $why = OwnRules::words($rule, 'when');
        $done = [];
        foreach ($rule->config['then'] as $step) {
            $done[] = match ($step['do']) {
                'label' => $this->label($lead, $step['label']),
                'assign' => $this->assign($lead, (int) $step['person'], $why),
                'tell' => $this->tell($lead, (int) $step['person'], $why),
                'message' => $this->send($lead, $step['text']),
                'stop' => $this->stop($lead, $why),
            };
        }
        $this->timeline->add($lead, 'step', "Your rule: {$why}", implode(' ', $done));

        return implode(' ', $done);
    }

    private function label(Lead $lead, string $label): string
    {
        // "Urgent" is the label the team already has.
        $key = array_search(mb_strtolower($label), array_map(mb_strtolower(...), LeadDesk::LABELS), true) ?: $label;
        $lead->hasLabel($key) || $lead->update(['labels' => [...$lead->labels, $key]]);

        return "It got the label {$label}.";
    }

    private function assign(Lead $lead, int $person, string $why): string
    {
        $to = User::query()->where('is_active', true)->find($person);
        if ($to === null) {
            return 'It stayed where it was, because the person in the rule has left.';
        }
        try {
            $this->desk->transfer($lead, $to, "Your rule: {$why}");
        } catch (UserFacing) {
            return "{$to->name} had it already.";
        }

        return "It went to {$to->name}.";
    }

    private function tell(Lead $lead, int $person, string $why): string
    {
        $to = User::query()->where('is_active', true)->find($person);
        if ($to === null) {
            return 'Nobody was told, because the person in the rule has left.';
        }
        $this->notices->ask($to, "Look at {$lead->name}", "Your rule: {$why}.", $lead);

        return "{$to->name} was told.";
    }

    private function send(Lead $lead, string $text): string
    {
        [$message, $reason] = $this->outbox->reach($lead, strtr($text, ['{name}' => $lead->firstName(), '{place}' => $lead->destination ?? 'your trip']), ['starts_ladder' => false]);

        return $message ? 'They got your message.' : "Your message could not go out: {$reason}";
    }

    private function stop(Lead $lead, string $why): string
    {
        $this->desk->setAutomation($lead, ['paused' => true, 'reason' => Str::limit("Your rule: {$why}", 250)] + ($lead->automation ?? []));
        $lead->update(['needs_human' => true, 'needs_human_reason' => 'Your rule stopped the automatic messages, so a person has to answer.']);

        return 'Automatic messages are off.';
    }
}
