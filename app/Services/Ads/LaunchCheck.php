<?php

namespace App\Services\Ads;

use App\Models\Integration;

/**
 * Is a campaign complete enough to start? A platform would only refuse it some
 * minutes later, so the person hears it here, next to the field.
 */
class LaunchCheck
{
    public function __construct(private readonly AdPlatforms $platforms, private readonly AdAudiences $audiences) {}

    /**
     * @param  array<string, mixed>  $campaign  Columns of the campaigns table
     * @return array<string, string> what is missing, by field of the form
     */
    public function problems(array $campaign): array
    {
        $channels = $campaign['channels'] ?? [];
        $creative = $campaign['creative'] ?? [];
        $accounts = $this->platforms->accounts()->only(AdDesk::accountsNeeded($channels));
        $hasBudget = ($campaign['budget_daily'] ?? null) || ($campaign['budget_total'] ?? null);

        $problems = array_filter([
            'channels' => $channels === [] ? 'Choose at least one channel.' : null,
            'budget' => ! $hasBudget && array_diff($channels, AdPlatforms::FREE) !== [] ? 'Set a budget.' : null,
            'starts_on' => empty($campaign['starts_on']) ? 'Pick a start date.' : null,
        ]);
        // A search ad has short lines of its own instead.
        if ($channels !== ['google']) {
            $problems += array_filter(['creative.headline' => empty($creative['headline']) ? 'Write a headline.' : null, 'creative.text' => empty($creative['text']) ? 'Write the ad text.' : null]);
        }

        if ($accounts->isNotEmpty()) {
            $problems += array_filter([
                'ends_on' => match (true) {
                    ! empty($campaign['ends_on']) && $campaign['ends_on'] < agency()->today()->toDateString() => 'This day has passed.',
                    ! empty($campaign['budget_total']) && empty($campaign['ends_on']) => 'A total budget needs an end date, so it can be spread over the days.',
                    default => null,
                },
                'creative.tap' => $this->tapProblem($accounts->has('meta_ads') ? $creative['tap'] ?? 'form' : 'page', $accounts->contains(fn (Integration $account) => $account->isLive())),
                'audience.groups' => $this->groupProblem($campaign['audience'] ?? [], $accounts->all()),
            ]);
        }
        if ($accounts->has('meta_ads') && empty($creative['photo'])) {
            $problems += ['creative.photo' => 'Add a photo. Facebook and Instagram show no ad without one.'];
        }
        if ($accounts->has('google_ads')) {
            $problems += array_filter([
                'creative.keywords' => empty($creative['keywords']) ? 'Type at least one thing people search for, such as "Bhutan tour package".' : null,
                'creative.headlines' => count($creative['headlines'] ?? []) < 3 ? 'Google needs at least 3 short headlines.' : null,
                'creative.texts' => count($creative['texts'] ?? []) < 2 ? 'Google needs at least 2 lines of text.' : null,
            ]);
        }

        return $problems;
    }

    private function tapProblem(string $tap, bool $isLive): ?string
    {
        // Both platforms only show a form that says how the details are used.
        if ($tap === 'form' && $isLive && blank(agency()->setting('leads.privacy_url'))) {
            return 'A form inside the ad needs a link to your privacy page. Add it in Settings, New leads, or choose something else here.';
        }

        return $tap === 'page' && Integration::for('website_form')?->status === 'disconnected' ? 'Your enquiry form is closed, so the ad would open an empty page. Open it in Settings, New leads.' : null;
    }

    /** @param array<string, Integration> $accounts */
    private function groupProblem(array $who, array $accounts): ?string
    {
        if (empty($who['groups']) && empty($who['alike'])) {
            return null;
        }
        foreach ($accounts as $account) {
            if (! $this->audiences->isOn($account)) {
                return $this->audiences->whyMissing($account, [...$who['groups'] ?? [], ...$who['alike'] ?? []][0]);
            }
        }

        return null;
    }
}
