<?php

namespace App\Services\Automation;

use App\Enums\Channel;
use App\Enums\Page;
use App\Http\Present;
use App\Models\Automation;
use App\Models\Campaign;
use App\Models\User;
use App\Services\Leads\LeadDesk;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Rules an agency makes itself: "when a lead mentions honeymoon, put a label on
 * it and give it to Arjun". Each is a row in automations with "if" and "then"
 * in its config. LeadRules and AdRules carry them out.
 */
class OwnRules
{
    /** A rule is about one of these. The area says on which page it is listed. */
    public const ABOUT = ['lead' => 'crm', 'campaign' => 'marketing'];

    /** What a rule can look for. The words in brackets are what a person fills in. */
    public const WHEN = [
        'lead' => [
            'says' => 'mentions {words}', 'place' => 'wants to go to {place}', 'campaign' => 'comes from the campaign {campaign}', 'channel' => 'comes in on {channel}',
            'worth' => 'has a trip worth {amount} or more', 'people' => 'travels with {count} people or more', 'soon' => 'leaves within {days} days',
        ],
        'campaign' => [
            'lead_cost' => 'pays more than {amount} for a lead in {days} days', 'booking_cost' => 'pays more than {amount} for a booking in {days} days',
            'no_leads' => 'spends {amount} without a lead in {days} days', 'no_bookings' => 'spends {amount} without a booking in {days} days',
            'leads' => 'brings {count} leads in {days} days', 'bookings' => 'books {count} times in {days} days',
        ],
    ];

    /** What it can do then, in the order it is done. */
    public const THEN = [
        'lead' => ['label' => 'put the label {label} on it', 'assign' => 'give it to {person}', 'tell' => 'tell {person}', 'message' => 'send them: {text}', 'stop' => 'stop the automatic messages'],
        'campaign' => ['pause' => 'pause it', 'raise' => 'raise its budget by {percent}%, up to {amount} a day', 'lower' => 'lower its budget by {percent}%', 'tell' => 'tell {person}'],
    ];

    /** Steps that change a budget. They belong to the same plan as the rule that raises the budget of a winner. */
    private const BUDGET_STEPS = ['raise', 'lower'];

    /** @return array<string, string> what a rule can do in the plan of this agency */
    public static function steps(string $about): array
    {
        return agency()->allows('ads.budget_shift') ? self::THEN[$about] : Arr::except(self::THEN[$about], self::BUDGET_STEPS);
    }

    /** A rule about ads needs a plan with ads, and one that has all of its steps. */
    public static function isInPlan(array $config): bool
    {
        return $config['about'] !== 'campaign'
            || (agency()->allows('ads.automation') && array_diff(array_column($config['then'], 'do'), array_keys(self::steps('campaign'))) === []);
    }

    /** @return Collection<int, Automation> the ones that are on */
    public static function active(string $about): Collection
    {
        return Automation::query()->where('is_own', true)->where('area', self::ABOUT[$about])->where('enabled', true)->orderBy('id')->get();
    }

    /** @return array<int, string> what a part of a rule needs, such as amount and days */
    public static function needs(string $sentence): array
    {
        preg_match_all('/\{(\w+)\}/', $sentence, $found);

        return $found[1];
    }

    /** "A lead mentions honeymoon and wants to go to Bhutan", or what happens then. */
    public static function words(Automation $rule, string $part): string
    {
        $about = $rule->config['about'];
        $sentences = $part === 'when' ? self::WHEN[$about] : self::THEN[$about];
        $said = collect($rule->config[$part === 'when' ? 'if' : 'then'] ?? [])->map(fn (array $row) => self::fill($sentences[$row['is'] ?? $row['do']] ?? '', $row))->filter();

        return $part === 'when' ? ($about === 'lead' ? 'A lead ' : 'A campaign ').$said->implode(' and ') : Str::ucfirst($said->join(', ', ' and '));
    }

    /** @param array{about: string, if: array, then: array} $config */
    public function save(Automation $rule, array $config, User $by): Automation
    {
        $order = array_flip(array_keys(self::THEN[$config['about']]));
        usort($config['then'], fn (array $a, array $b) => $order[$a['do']] <=> $order[$b['do']]);
        $rule->fill(['area' => self::ABOUT[$config['about']], 'group' => 'Your own', 'config' => $config, 'is_own' => true]);
        $rule->exists || $rule->fill(['key' => 'own-'.Str::lower(Str::random(12)), 'enabled' => true, 'created_by' => $by->id, 'sort' => 1000]);
        // The columns hold a copy for whoever reads the table. The page always writes the sentence fresh.
        $rule->fill(['when_text' => Str::limit(self::words($rule, 'when'), 250), 'then_text' => Str::limit(self::words($rule, 'then'), 250)])->save();

        return $rule;
    }

    /** The card with the agency's own rules, in Settings and on the Marketing page. */
    public function page(User $user): array
    {
        $may = collect(self::ABOUT)->map(fn (string $area, string $about) => $this->mayChange($user, $about))->all();

        return [
            'rules' => Automation::query()->where('is_own', true)->orderBy('id')->get()->map(Present::automation(...)),
            'may' => $may, 'options' => in_array(true, $may, true) ? $this->options() : null,
        ];
    }

    /** Whoever may change leads or ads without asking, may also let a rule do it. */
    public function mayChange(User $user, string $about): bool
    {
        $isAds = $about === 'campaign';

        return (! $isAds || agency()->allows('ads.automation')) && ($user->canOpen(Page::Settings, 3) || $user->canOpen($isAds ? Page::Marketing : Page::Leads, 3));
    }

    /** What the box for a rule offers. */
    private function options(): array
    {
        return [
            'when' => self::WHEN, 'then' => ['lead' => self::steps('lead'), 'campaign' => self::steps('campaign')],
            // Nobody is told about a page they can't open.
            'people' => User::query()->with('role')->where('is_active', true)->orderBy('name')->get()->map(fn (User $user) => $user->only(['id', 'name']) + ['lead' => $user->canOpen(Page::Leads), 'campaign' => $user->canOpen(Page::Marketing)])->all(),
            'campaigns' => Campaign::query()->latest('id')->limit(100)->get(['id', 'name'])->map->only(['id', 'name'])->all(),
            'channels' => array_map(fn (Channel $channel) => ['id' => $channel->value, 'name' => $channel->label()], Channel::cases()),
            'labels' => array_values(LeadDesk::LABELS),
        ];
    }

    private static function fill(string $sentence, array $row): string
    {
        return (string) preg_replace_callback('/\{(\w+)\}/', fn (array $m) => match ($m[1]) {
            'words' => '"'.str_replace(', ', '" or "', $row['words']).'"',
            'place' => str_replace(', ', ' or ', $row['place']),
            'amount' => agency()->money($row['amount']),
            'person' => User::query()->whereKey($row['person'])->value('name') ?? 'someone who has left',
            'campaign' => Campaign::query()->withTrashed()->whereKey($row['campaign'])->value('name') ?? 'that is gone',
            'channel' => Channel::tryFrom($row['channel'])?->label() ?? $row['channel'],
            'text' => '"'.Str::limit($row['text'], 90).'"',
            default => (string) $row[$m[1]],
        }, $sentence);
    }
}
