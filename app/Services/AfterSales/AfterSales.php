<?php

namespace App\Services\AfterSales;

use App\Enums\Channel;
use App\Enums\LeadStatus;
use App\Exceptions\UserFacing;
use App\Models\AftersalesRule;
use App\Models\Customer;
use App\Models\Outreach;
use App\Models\User;
use App\Services\Customers\CustomerBook;
use App\Services\Messaging\Outbox;
use App\Support\Sql;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Messages to people who have already travelled. A rule says who, what, on
 * which channel and when. Each person gets each rule at most once per trip,
 * birthday or date: the unique dedupe_key on outreach makes sure of it.
 */
class AfterSales
{
    /** Hour of the day, where the agency is, that automatic messages go out. */
    private const SEND_HOUR = 10;

    private const LAST_HOUR = 19;

    /** If the server was down, catch up on people from the last few days. */
    private const CATCH_UP_DAYS = 3;

    public const PLACEHOLDERS = ['name', 'dest', 'occasion'];

    public function __construct(private readonly CustomerBook $book, private readonly Outbox $outbox) {}

    /** Everyone a rule would write to right now. */
    public function audience(AftersalesRule $rule): Builder
    {
        $trigger = $rule->trigger;
        $today = agency()->today();
        $query = $this->book->inSegment($this->book->travelled(), $rule->segment)->whereNull('marketing_paused_at');

        match ($trigger['kind'] ?? 'date') {
            'after_trip' => $query->whereBetween('last_back_on', [$today->subDays($trigger['days'] + self::CATCH_UP_DAYS), $today->subDays($trigger['days'])]),
            'on_day' => $this->onDay($query, $trigger['occasion'] ?? null),
            'quiet' => $query->where('last_back_on', '<=', $today->subMonths($trigger['months']))->where('last_back_on', '>', $today->subMonths($trigger['months'] + 6)),
            default => null,
        };

        if ($this->isOffer($rule)) {
            $this->leaveBusyPeopleAlone($query);
        }

        // Someone's own switch for this rule, set on the lead page.
        return $query->whereNotExists(fn ($q) => $q->from('leads')->whereColumn('leads.customer_id', 'customers.id')->whereNull('leads.deleted_at')
            ->where(fn ($q) => $q->where('leads.automation->paused', true)->orWhereJsonContains('leads.automation->off', "aftersales:{$rule->id}")));
    }

    /** Send everything that is due for the current agency. Called every hour. */
    public function runDue(): int
    {
        if (! agency()->allows('aftersales')) {
            return 0;
        }
        $now = agency()->now();
        $sent = 0;

        foreach (AftersalesRule::query()->where('enabled', true)->whereNull('completed_at')->with('template')->get() as $rule) {
            if ($rule->type === 'once') {
                $due = CarbonImmutable::parse(($rule->trigger['date'] ?? '2999-01-01').' '.($rule->trigger['time'] ?? '10:00'), agency()->timezone);
                if ($due->isFuture()) {
                    continue;
                }
                // The day has long passed, for example while the plan was paused. A person picks a new one.
                if ($due->lt($now->subDays(2))) {
                    $rule->update(['enabled' => false]);

                    continue;
                }
                $sent += $this->run($rule);
                $rule->update(['completed_at' => now()]);
            } elseif ($this->isDueToday($rule, $now)) {
                $sent += $this->run($rule);
            }
        }

        return $sent;
    }

    /** Once a day, in the daytime. A rule that was changed after the send hour waits until tomorrow. */
    private function isDueToday(AftersalesRule $rule, CarbonImmutable $now): bool
    {
        $start = $now->setTime(self::SEND_HOUR, 0);

        return $now->gte($start) && $now->hour < self::LAST_HOUR && $rule->updated_at->lt($start) && ($rule->last_run_at === null || $rule->last_run_at->lt($start));
    }

    public function run(AftersalesRule $rule): int
    {
        $sent = 0;
        // By id, because someone who just got an offer leaves the audience while the loop is running.
        foreach ($this->audience($rule)->lazyById(200) as $customer) {
            $sent += $this->sendRule($rule, $customer) ? 1 : 0;
        }
        $rule->update(['last_run_at' => now()]);

        return $sent;
    }

    private function sendRule(AftersalesRule $rule, Customer $customer): bool
    {
        $occasion = $this->occasionToday($customer, $rule);
        $key = match ($rule->trigger['kind'] ?? 'date') {
            'on_day' => "rule:{$rule->id}:{$occasion}:".agency()->today()->year,
            'date' => "rule:{$rule->id}",
            default => "rule:{$rule->id}:trip:{$customer->last_trip_id}",
        }.":customer:{$customer->id}";

        try {
            return $this->deliver($customer, Channel::from($rule->channel), $rule->message, $key, $rule, $occasion) !== null;
        } catch (UserFacing $e) {
            Log::info('After-sales message not sent', ['rule' => $rule->id, 'customer' => $customer->id, 'reason' => $e->getMessage()]);

            return false;
        }
    }

    /** One message to one person, written by a team member. */
    public function sendByHand(Customer $customer, Channel $channel, string $text, User $by): Outreach
    {
        if ($customer->marketing_paused_at !== null) {
            throw new UserFacing("{$customer->name} asked not to get offers.");
        }

        return $this->deliver($customer, $channel, $text, 'hand:'.$customer->id.':'.now()->getTimestampMs(), null, null, $by);
    }

    /** Send the message to the person who is writing it. */
    public function test(User $user, Channel $channel, string $text): void
    {
        $address = $channel === Channel::Email ? $user->email : $user->phone;
        if (blank($address)) {
            throw new UserFacing('Add your phone number in Account, My profile first.');
        }
        $me = Customer::query()->firstOrNew($channel === Channel::Email ? ['email' => $user->email] : ['phone' => $user->phone]);
        $conversation = $this->outbox->openForCustomer($me->exists ? $me : tap($me->fill(['name' => "{$user->name} (test)", 'source' => 'Test']))->save(), $channel);
        $this->outbox->send($conversation, $this->fill($text, $user->name, 'Bhutan', 'birthday'), 'system', $user, ['subject' => 'Test message', 'starts_ladder' => false]);
    }

    /** null when this person already got it. */
    private function deliver(Customer $customer, Channel $channel, string $text, string $key, ?AftersalesRule $rule, ?string $occasion, ?User $by = null): ?Outreach
    {
        $body = $this->fill($text, $customer->firstName(), $customer->getAttributes()['last_destination'] ?? null, $occasion);
        // The unique index claims the message, so a second worker stops here.
        $claimed = Outreach::query()->insertOrIgnore([
            'agency_id' => agency()->id, 'aftersales_rule_id' => $rule?->id, 'customer_id' => $customer->id, 'channel' => $channel->value,
            'body' => $body, 'dedupe_key' => $key, 'status' => 'failed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($claimed === 0) {
            return null;
        }
        $outreach = Outreach::query()->where('dedupe_key', $key)->firstOrFail();

        return DB::transaction(function () use ($outreach, $customer, $channel, $body, $rule, $occasion, $by) {
            $conversation = $this->outbox->openForCustomer($customer, $channel) ?? throw new UserFacing("{$customer->name} has no {$channel->label()} contact.");
            $message = $this->outbox->send($conversation, $body, $by ? 'user' : 'system', $by, [
                'subject' => $rule?->name ?? 'A message from '.agency()->name, 'starts_ladder' => false, 'template' => $rule?->template,
                'values' => ['name' => $customer->firstName(), 'dest' => $customer->getAttributes()['last_destination'] ?? 'your trip', 'occasion' => $occasion ?? ''],
            ]);
            $outreach->update(['message_id' => $message->id, 'status' => 'sent', 'sent_at' => now()]);

            return $outreach;
        });
    }

    public function fill(string $text, string $name, ?string $destination, ?string $occasion = null): string
    {
        return strtr($text, ['{name}' => $name, '{dest}' => $destination ?: 'your last trip', '{occasion}' => $occasion ?: 'special day']);
    }

    /** @return array<int, array{sent: int, opened: int, replied: int, booked: int}> keyed by rule id */
    public function results(): array
    {
        return Outreach::query()->leftJoin('messages', 'messages.id', '=', 'outreach.message_id')->where('outreach.status', 'sent')->whereNotNull('aftersales_rule_id')
            ->groupBy('aftersales_rule_id')
            ->selectRaw('aftersales_rule_id, count(*) as sent, count(coalesce(outreach.opened_at, messages.read_at)) as opened, count(outreach.replied_at) as replied, count(outreach.booked_at) as booked')
            ->get()->keyBy('aftersales_rule_id')->map(fn ($row) => ['sent' => (int) $row->sent, 'opened' => (int) $row->opened, 'replied' => (int) $row->replied, 'booked' => (int) $row->booked])->all();
    }

    /** Win-back messages and season offers. Thanks and wishes are not offers. */
    private function isOffer(AftersalesRule $rule): bool
    {
        return in_array($rule->trigger['kind'] ?? 'date', ['quiet', 'date'], true);
    }

    /** Offers skip people we are already talking to, who are about to travel, or who had one lately. */
    private function leaveBusyPeopleAlone(Builder $query): void
    {
        $limit = max(1, (int) agency()->setting('aftersales.max_per_month'));

        $query->whereNull('next_trip_on')
            ->whereNotExists(fn ($q) => $q->from('leads')->whereColumn('leads.customer_id', 'customers.id')->whereNull('leads.deleted_at')
                ->whereIn('leads.status', LeadStatus::openValues())->where('leads.updated_at', '>', now()->subDays(30)))
            ->whereRaw("(select count(*) from outreach o left join aftersales_rules r on r.id = o.aftersales_rule_id where o.customer_id = customers.id and o.status = 'sent' and o.sent_at > ? and (r.id is null or ".Sql::choose("json_unquote(json_extract(r.trigger, '$.kind'))", "r.trigger->>'kind'")." in ('quiet', 'date'))) < ?", [now()->subDays(30), $limit]);
    }

    private function onDay(Builder $query, ?string $occasion): Builder
    {
        return match ($occasion) {
            'birthday' => $this->book->occasionWithin($query, 'born_on', 0, 0),
            'anniversary' => $this->book->occasionWithin($query, 'married_on', 0, 0),
            default => $query->where(fn (Builder $q) => $this->book->occasionWithin($q, 'born_on', 0, 0)->orWhere(fn (Builder $or) => $this->book->occasionWithin($or, 'married_on', 0, 0))),
        };
    }

    private function occasionToday(Customer $customer, AftersalesRule $rule): ?string
    {
        if (($rule->trigger['kind'] ?? null) !== 'on_day') {
            return null;
        }
        $today = agency()->today()->format('md');

        return $rule->trigger['occasion'] ?? ($customer->born_on?->format('md') === $today ? 'birthday' : 'anniversary');
    }
}
