<?php

namespace App\Services\Ads;

use App\Models\AdAudience;
use App\Models\Integration;
use App\Services\Marketing\Audiences;
use App\Support\ContactCode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Keeps our groups of travellers in an ad account the same as here: new people
 * come in, and those who want no offers any more are taken out. Only where the
 * agency has switched it on, because it hands over (coded) contact details.
 */
class AdAudiences
{
    /** Stands for nobody. The platforms do not take a list without anyone in it. */
    private const NOBODY = 'nobody@example.invalid';

    public function __construct(private readonly AdPlatforms $platforms, private readonly Audiences $groups) {}

    public function isOn(Integration $account): bool
    {
        return (bool) ($account->config['sends_groups'] ?? false);
    }

    /** Called with every look at the ad account. The lists are compared once a day, or when a person asks for it. */
    public function run(Integration $account, bool $isAsked = false): void
    {
        if (! $this->isOn($account)) {
            return;
        }
        $isDue = Cache::add("ad-groups:{$account->id}:".AdPlatforms::idOf($account).':'.agency()->today()->toDateString(), true, now()->addDays(2)) || $isAsked;
        foreach (array_keys(Audiences::GROUPS) as $group) {
            $list = $this->list($account, $group);
            if ($isDue || ($list->exists && $list->status === 'waiting' && $list->fingerprint === null)) {
                $this->send($account, $list);
            }
        }
        AdAudience::query()->where('provider', $account->provider)->where('account_id', AdPlatforms::idOf($account))->whereNotNull('external_id')->get()
            ->filter(fn (AdAudience $list) => $isDue || $list->status === 'waiting')->each(fn (AdAudience $list) => $this->look($account, $list));
    }

    /**
     * The id an ad needs to be shown to a group or hidden from it. Null when
     * the ad account does not have the group.
     *
     * @param  bool  $evenEmpty  Also a group without people. Somebody may come in while the ad runs
     */
    public function idFor(Integration $account, string $group, bool $evenEmpty = false): ?string
    {
        if (! $this->isOn($account)) {
            return null;
        }
        $list = $this->list($account, $group);
        $list->external_id ?? $this->send($account, $list, $evenEmpty);

        return $list->external_id;
    }

    /** What to tell a person when idFor() gives nothing. */
    public function whyMissing(Integration $account, string $group): string
    {
        $name = '"'.Audiences::GROUPS[$group]['name'].'"';
        $note = $this->list($account, $group)->note;

        return match (true) {
            ! $this->isOn($account) => "Your groups are not in {$account->definition()['name']} yet. Switch them on in Settings, Marketing.",
            filled($note) => "The group {$name} is not in your ad account yet. {$note}",
            default => "Nobody is in the group {$name} yet.",
        };
    }

    public function isTooSmall(Integration $account, string $group): bool
    {
        return $this->list($account, $group)->status === 'small';
    }

    /** People who are like a group. It is made the first time an ad asks for it. */
    public function alikeIdFor(Integration $account, string $group): ?string
    {
        $driver = $this->platforms->driver($account);
        $alike = $this->list($account, $group, 'alike');
        if ($alike->external_id === null && $driver->findsAlike() && $this->idFor($account, $group) !== null) {
            $driver->makeAlike($account, $alike, $this->list($account, $group));
            $alike->fill(['status' => 'waiting', 'sent_at' => now()])->save();
        }

        return $alike->external_id;
    }

    /** @return array<int, array<string, mixed>> each group with what the ad account made of it */
    public function overview(Integration $account): array
    {
        $lists = AdAudience::query()->where('provider', $account->provider)->where('account_id', AdPlatforms::idOf($account))->orderBy('kind')->get()->groupBy('group');

        return collect($this->groups->all())->map(fn (array $group) => ['key' => $group['key'], 'name' => $group['name'], 'icon' => $group['icon'], 'people' => $group['count'],
            'lists' => ($lists[$group['key']] ?? collect())->map(fn (AdAudience $list) => ['kind' => $list->kind, 'status' => $list->status, 'note' => $list->note, 'people' => $list->people, 'sent_at' => $list->sent_at])->values()])->all();
    }

    private function list(Integration $account, string $group, string $kind = 'people'): AdAudience
    {
        return AdAudience::query()->firstOrNew(
            ['provider' => $account->provider, 'account_id' => AdPlatforms::idOf($account), 'group' => $group, 'kind' => $kind],
            ['is_practice' => $account->isSandbox()],
        );
    }

    private function send(Integration $account, AdAudience $list, bool $evenEmpty = false): void
    {
        $codes = $this->groups->codes($list->group, $account->provider === 'google_ads');
        sort($codes);
        $fingerprint = hash('sha256', (string) json_encode($codes));
        if ($list->fingerprint === $fingerprint || ($codes === [] && $list->external_id === null && ! $evenEmpty)) {
            return;
        }

        $list->people = count($codes);
        try {
            $this->platforms->driver($account)->sendAudience($account, $list, $codes ?: [[ContactCode::email(self::NOBODY), '', '', '']]);
            $list->fill(['status' => 'waiting', 'note' => null, 'fingerprint' => $fingerprint, 'sent_at' => now()]);
        } catch (AdFailed $e) {
            // Tried again tomorrow, or in half an hour when the platform was only busy.
            $list->fill(['status' => $e->canRetry ? 'waiting' : 'failed', 'fingerprint' => null, 'note' => Str::limit($e->getMessage(), 480)]);
        }
        $list->save();
    }

    /** A platform needs some time to find the people. Right after sending it would say that there are none. */
    private function look(Integration $account, AdAudience $list): void
    {
        if ($list->status === 'failed' || ($list->sent_at?->gt(now()->subHour()) && ! $account->isSandbox())) {
            return;
        }
        try {
            $this->platforms->driver($account)->checkAudience($account, $list);
            $list->save();
        } catch (AdFailed) {
            // The list is there. Whether it is ready can wait for the next look.
        }
    }
}
