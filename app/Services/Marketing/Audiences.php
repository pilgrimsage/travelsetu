<?php

namespace App\Services\Marketing;

use App\Enums\LeadStatus;
use App\Models\Customer;
use App\Models\Lead;
use App\Services\Automation\Automations;
use App\Services\Customers\CustomerBook;
use App\Services\Leads\LeadTimeline;
use App\Support\ContactCode;
use Illuminate\Database\Eloquent\Builder;

/**
 * Groups of people for an ad account. AdAudiences keeps them up to date there.
 * Without a connected account the same codes can be downloaded and uploaded by
 * hand.
 */
class Audiences
{
    public const GROUPS = [
        'next_30' => ['name' => 'Travelling in the next 30 days', 'why' => 'Leave them out of your ads, they have booked', 'icon' => 'plane'],
        'quiet' => ['name' => 'Went quiet', 'why' => 'They asked and stopped answering. Show them an offer', 'icon' => 'clock'],
        'quoted' => ['name' => 'Quoted but never booked', 'why' => 'An offer with an end date often brings them back', 'icon' => 'file-invoice'],
        'five_stars' => ['name' => 'Gave five stars', 'why' => 'Your best source of new people. Ask them to bring a friend', 'icon' => 'star'],
        'came_home' => ['name' => 'Home from a trip', 'why' => 'They know you. Show them where to go next', 'icon' => 'home'],
        'honeymoon' => ['name' => 'Honeymooners', 'why' => 'An anniversary or a first family trip comes next', 'icon' => 'heart'],
        'repeat' => ['name' => 'Booked again', 'why' => 'They trust you. Offer them the next season first', 'icon' => 'repeat'],
    ];

    /** Groups that a rule fills. While it is off, nobody new comes in. */
    public const FILLED_BY = ['quiet' => 'retarget_quiet', 'came_home' => 'repeat_audience'];

    public function __construct(private readonly CustomerBook $book, private readonly Automations $automations, private readonly LeadTimeline $timeline) {}

    /** Put people in the two groups that a rule fills. Each person comes in once. */
    public function fill(): void
    {
        if ($this->automations->isOn('retarget_quiet')) {
            $days = (int) $this->automations->config('retarget_quiet', 'days', 7);
            Lead::query()->whereIn('status', LeadStatus::openValues())->where('last_outbound_at', '<', now()->subDays($days))
                ->where(fn ($q) => $q->whereNull('last_inbound_at')->orWhereColumn('last_inbound_at', '<', 'last_outbound_at'))
                ->whereJsonDoesntContain('labels', 'retarget')->limit(500)->get()
                ->each(fn (Lead $lead) => $this->automations->once('retarget_quiet', "lead:{$lead->id}", function () use ($lead, $days) {
                    $lead->update(['labels' => [...$lead->labels, 'retarget']]);
                    $this->timeline->add($lead, 'step', 'Added to the retargeting list', "No answer for {$days} days.");
                }, $lead));
        }
        if ($this->automations->isOn('repeat_audience')) {
            $days = (int) $this->automations->config('repeat_audience', 'days', 30);
            $this->book->travelled()->where('last_back_on', '<=', agency()->today()->subDays($days))->whereJsonDoesntContain('labels', 'repeat_audience')->limit(500)->get()
                ->each(fn (Customer $customer) => $this->automations->once('repeat_audience', "customer:{$customer->id}", function () use ($customer) {
                    $real = Customer::query()->findOrFail($customer->id);
                    $real->update(['labels' => [...$real->labels, 'repeat_audience']]);
                }, $customer));
        }
    }

    /** @return array<int, array{key: string, name: string, why: string, icon: string, count: int, segment: ?string}> */
    public function all(): array
    {
        return collect(self::GROUPS)->map(fn (array $group, string $key) => ['key' => $key, 'count' => $this->people($key)->count(), 'segment' => array_key_exists($key, CustomerBook::AFTERSALES) ? $key : null] + $group)->values()->all();
    }

    /** People who do not want offers are never part of a group. */
    public function people(string $group): Builder
    {
        return match ($group) {
            'quoted' => $this->leads()->whereNotNull('quoted_amount')->whereNull('won_at')->whereIn('stage', ['quoted', 'lost']),
            // The label stays when they write again, so look at who spoke last.
            'quiet' => $this->leads()->whereJsonContains('labels', 'retarget')->whereIn('status', LeadStatus::openValues())
                ->where(fn ($q) => $q->whereNull('last_inbound_at')->orWhereColumn('last_inbound_at', '<', 'last_outbound_at')),
            'came_home' => $this->customers()->whereJsonContains('labels', 'repeat_audience'),
            'next_30' => $this->customers()->whereBetween('next_trip_on', [agency()->today(), agency()->today()->addDays(30)]),
            default => $this->book->inSegment($this->customers(), $group),
        };
    }

    /**
     * One row for each person who has an email or a phone number: email and
     * phone, and for Meta also first and last name.
     *
     * @return array<int, array<int, string>>
     */
    public function codes(string $group, bool $forGoogle): array
    {
        return $this->people($group)->where(fn ($q) => $q->whereNotNull('phone_norm')->orWhereNotNull('email'))->get()
            ->unique(fn (Customer|Lead $p) => $p->phone_norm ?? $p->email)
            ->map(function (Customer|Lead $person) use ($forGoogle) {
                [$first, $last] = array_pad(explode(' ', trim($person->name), 2), 2, '');
                $contact = [ContactCode::email($person->email, $forGoogle), ContactCode::phone($person->phone_norm, $forGoogle)];

                return $forGoogle ? $contact : [...$contact, ContactCode::name($first), ContactCode::name($last)];
            })->values()->all();
    }

    /** The codes with a heading, as a file for the ad account. */
    public function rows(string $group, bool $forGoogle): array
    {
        return [$forGoogle ? ['Email', 'Phone'] : ['email', 'phone', 'fn', 'ln'], ...$this->codes($group, $forGoogle)];
    }

    private function leads(): Builder
    {
        return Lead::query()->where(fn ($q) => $q->whereNull('automation->reason')->orWhere('automation->reason', '<>', 'They asked us to stop'))->whereDoesntHave('customer', fn ($q) => $q->whereNotNull('marketing_paused_at'));
    }

    private function customers(): Builder
    {
        return $this->book->query()->whereNull('marketing_paused_at');
    }
}
