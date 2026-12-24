<?php

namespace Database\Seeders\Demo;

use App\Enums\Channel;
use App\Models\AftersalesRule;
use App\Models\AiUsage;
use App\Models\Appointment;
use App\Models\Automation;
use App\Models\CalendarEvent;
use App\Models\Call;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Outreach;
use App\Models\Referral;
use App\Models\Review;
use App\Models\Task;
use App\Models\TeamChannel;
use App\Models\User;
use App\Services\AfterSales\Reviews;
use App\Services\Automation\OwnRules;
use App\Services\Team\TeamRoom;
use App\Support\Sequence;

/**
 * What happens around the trips: calls, reviews, tasks, team chat, suppliers.
 */
class DailyPart
{
    public function __construct(private readonly Reviews $reviews, private readonly TeamRoom $room, private readonly OwnRules $rules) {}

    public function run(DemoData $data, User $owner): void
    {
        $this->customers($data);
        $this->suppliers($data);
        $this->calls($data);
        $this->feedback($data);
        $this->aftersales($data);
        $this->aiUse($data);
        $this->calendar($data, $owner);
        $this->teamChat($data, $owner);
        $this->rules($data, $owner);
    }

    private function customers(DemoData $data): void
    {
        $preferences = [
            'Vikram Mehta' => ['hotel' => '5 Star', 'meal' => 'Vegetarian breakfast', 'seat' => 'Aisle', 'likes' => 'Quiet villas, spa'],
            'Rohit Das' => ['hotel' => '3 Star Premium', 'meal' => 'No beef', 'likes' => 'Slow days, photography'],
            'Meera Joshi' => ['hotel' => '4 Star', 'meal' => 'Jain food', 'seat' => 'Window', 'likes' => 'Houseboats, hills'],
        ];
        foreach ($data->rows['customers'] as $row) {
            Customer::query()->where('name', $row['name'])->first()?->update([
                'born_on' => $row['born'] ?? null, 'married_on' => $row['married'] ?? null, 'notes' => $data->fill($row['note']), 'preferences' => $preferences[$row['name']] ?? [],
            ]);
        }

        // Birthdays spread through the year for everyone else, a few of them soon.
        foreach (Customer::query()->whereNull('born_on')->whereHas('trips')->orderBy('id')->get() as $i => $customer) {
            $customer->update(['born_on' => $data->date($i < 3 ? 2 + $i * 6 : 40 + $i * 13)->subYears(28 + $i)]);
        }

        $meera = Customer::query()->where('name', 'Meera Joshi')->first();
        Customer::query()->where('name', 'Rohit Das')->update(['referred_by_id' => $meera->id]);
        foreach ([['Meera Joshi', 'Rohit Das', 2], ['Vikram Mehta', 'David Mensah', 6], ['Imran Sheikh', null, null]] as [$from, $friend, $lead]) {
            Referral::query()->create([
                'customer_id' => Customer::query()->where('name', $from)->value('id'), 'lead_id' => $lead ? $data->leads[$lead]->id : null,
                'name' => $friend ?? 'Waiting for a friend', 'status' => match ($lead) {
                    2 => 'booked', 6 => 'received', default => 'asked'
                },
            ]);
        }
    }

    private function suppliers(DemoData $data): void
    {
        foreach (collect($data->rows['conversations'])->where('supplier', true) as $row) {
            $trip = $data->trips[$row['lead']]->load('items');
            $item = $trip->items->first(fn ($item) => $item->vendor_email && $item->kind->value === 'hotel' && $item->status !== 'confirmed') ?? $trip->items->first(fn ($item) => filled($item->vendor_email));
            $conversation = Conversation::query()->create([
                'kind' => 'supplier', 'trip_id' => $trip->id, 'channel' => Channel::Email, 'external_id' => $item->vendor_email,
                'contact_name' => $item->vendor ?? $item->name, 'ai_mode' => 'off', 'unread_count' => $row['unread'] ?? 0,
            ]);
            EnquiryPart::write($conversation, $data, $row['messages'], $data->team);
        }
    }

    private function calls(DemoData $data): void
    {
        foreach (collect($data->rows['calls'])->sortBy(fn ($row) => [$row['at'], $row['time']]) as $row) {
            $lead = $data->leads[$row['lead']];
            $at = $data->due($row['at'], $row['time']);
            $at = $at->isFuture() ? $at->subDay() : $at;
            $data->travel($at, fn () => Call::query()->create([
                'ref' => Sequence::reference('call', 'CL'), 'lead_id' => $lead->id, 'customer_id' => $lead->customer_id, 'user_id' => isset($row['agent']) ? $data->team[$row['agent']]->id : $lead->assigned_to,
                'by' => $row['by'], 'stage' => $row['stage'], 'status' => 'done', 'started_at' => $at, 'duration_seconds' => $row['seconds'], 'outcome' => $row['outcome'],
                'interest' => $row['interest'], 'mood' => $row['mood'] ?? null, 'intent' => $data->fill($row['intent'] ?? null), 'budget_note' => $row['budget'] ?? null,
                'objection' => $data->fill($row['objection'] ?? null), 'next_step' => $data->fill($row['next_step'] ?? null), 'next_step_at' => $at->addDay(), 'accuracy' => $row['by'] === 'ai' && $row['seconds'] ? $row['accuracy'] : null,
                'collected' => $row['collected'] ?? [], 'missing' => $row['missing'] ?? [], 'brief' => $data->fill($row['brief'] ?? null), 'promise' => $data->fill($row['promise'] ?? null),
                'highlights' => $data->fill($row['highlights'] ?? []), 'transcript' => $data->fill($row['transcript'] ?? []), 'consent_given' => ($row['transcript'] ?? []) ? true : null, 'provider' => 'sandbox',
            ]));
        }

        // Two that are planned: one for the AI, one for a person.
        foreach ([[10, 'ai', 'follow_up', 1, '11:30', 'Hotel hold ends soon, ask if they want to lock it'], [6, 'human', 'requested', 1, '15:30', 'Kenya group of 12, binding quote']] as [$no, $by, $stage, $day, $time, $aim]) {
            $lead = $data->leads[$no];
            Call::query()->create([
                'ref' => Sequence::reference('call', 'CL'), 'lead_id' => $lead->id, 'customer_id' => $lead->customer_id, 'user_id' => $lead->assigned_to, 'by' => $by, 'stage' => $stage,
                'status' => 'scheduled', 'scheduled_for' => $data->at($day, $time), 'next_step' => $aim, 'provider' => $by === 'ai' ? 'sandbox' : 'manual',
            ]);
        }
    }

    private function feedback(DemoData $data): void
    {
        $trip = $data->trips[14];
        $review = Review::query()->create(['trip_id' => $trip->id, 'customer_id' => $trip->customer_id, 'requested_at' => $data->at(-12, '10:30')]);
        $row = collect($data->rows['reviews'])->firstWhere('name', 'Imran Sheikh');
        $data->travel($data->at(-7, '21:10'), fn () => $this->reviews->submit($review, $row['rating'], $row['body'], true));
    }

    private function aftersales(DemoData $data): void
    {
        $customers = Customer::query()->with('trips')->whereHas('trips', fn ($q) => $q->booked())->orderBy('id')->get();
        // sent, opened, replied, booked over the last months
        foreach (['welcome_home' => [34, 31, 12, 2], 'review_request' => [28, 19, 7, 0], 'birthday' => [19, 18, 9, 3], 'quiet_12' => [11, 8, 3, 1]] as $key => [$sent, $opened, $replied, $booked]) {
            $rule = AftersalesRule::query()->where('key', $key)->first();
            for ($i = 0; $i < $sent; $i++) {
                $person = $customers[$i % $customers->count()];
                $at = now()->subDays(32 + $i * 8)->subMinutes($i * 37);
                Outreach::query()->create([
                    'aftersales_rule_id' => $rule->id, 'customer_id' => $person->id, 'channel' => $rule->channel, 'body' => strtr($rule->message, ['{name}' => $person->firstName(), '{dest}' => $person->trips->first()->destination]), 'dedupe_key' => "demo:{$key}:{$i}",
                    'status' => 'sent', 'sent_at' => $at, 'opened_at' => $i < $opened ? $at->addHours(2) : null, 'replied_at' => $i < $replied ? $at->addHours(5) : null, 'booked_at' => $i < $booked ? $at->addDays(9) : null,
                ]);
            }
        }
    }

    private function aiUse(DemoData $data): void
    {
        $services = collect(config('travelsetu.ai_services'))->keyBy('key');
        $rows = [];
        for ($day = 75; $day >= 0; $day--) {
            foreach (['chat' => [6, 18], 'summary' => [1, 5], 'voice' => [0, 9], 'whatsapp' => [1, 7]] as $key => [$min, $max]) {
                $units = mt_rand($min, $max);
                $service = $services[$key];
                $units && $rows[] = [
                    'agency_id' => agency()->id, 'service' => $key, 'purpose' => $key === 'chat' ? 'reply' : $key, 'vendor' => $service['vendor'], 'model' => $service['model'],
                    'units' => $units, 'cost' => $units * $service['rate'], 'created_at' => $data->at(-$day, '18:00'),
                ];
            }
        }
        AiUsage::query()->insert($rows);
    }

    private function calendar(DemoData $data, User $owner): void
    {
        foreach ([
            [0, '11:00', 30, 4, 'whatsapp_call', 'Manali dates and budget', 'arjun', 'confirmed'], [0, '13:00', 45, 3, 'video_call', 'Santorini plan, version 2', 'maya', 'confirmed'],
            [0, '16:30', 30, 5, 'whatsapp_call', 'Bhutan hotel category and final cost', 'maya', 'confirmed'], [1, '11:00', 45, 6, 'video_call', 'Kenya group of 12, binding quote', 'sara', 'confirmed'],
            [1, '17:00', 30, 14, 'office_visit', 'Papers for the next trip', 'sara', 'pending'], [2, '12:00', 30, 2, 'whatsapp_call', 'Permit papers and train ticket', 'sara', 'confirmed'],
            [3, '16:00', 45, 13, 'video_call', 'Kerala, final check', 'maya', 'confirmed'], [5, '14:30', 60, 7, 'office_visit', 'Goa offsite for 18 people', 'maya', 'confirmed'],
            [6, '11:00', 30, 1, 'whatsapp_call', 'Dubai and Maldives papers', 'maya', 'proposed'],
        ] as [$day, $time, $minutes, $no, $kind, $topic, $host, $status]) {
            $starts = agency()->localTime($data->date($day)->toDateString().' '.$time);
            Appointment::query()->create([
                'lead_id' => $data->leads[$no]->id, 'customer_id' => $data->leads[$no]->customer_id, 'user_id' => $data->team[$host]->id, 'kind' => $kind, 'title' => $topic,
                'starts_at' => $starts, 'ends_at' => $starts->addMinutes($minutes), 'status' => $status, 'by_ai' => $status !== 'pending',
            ]);
        }

        foreach ([
            ['Ground-floor rooms, GMVN guest houses', 3, 20, 'maya'], ['Send guest ID copies to Druk Hotels', 4, 2, 'sara'], ['Confirm Dubai Parks tickets', 5, 19, 'sara'],
            ['Collect passport copies for the villa', 6, 1, 'maya'], ['Book the helicopter seats', 21, 20, 'maya'], ['Chase the train waitlist', -1, 2, 'sara'],
        ] as [$title, $day, $trip, $who]) {
            Task::query()->create(['title' => $title, 'due_at' => $data->due($day, '18:00'), 'trip_id' => $data->trips[$trip]->id, 'lead_id' => $data->leads[$trip]->id, 'assigned_to' => $data->team[$who]->id, 'created_by' => $owner->id]);
        }
        foreach ([['Check new leads', 0, '09:00', true, null], ['Make the Bhutan plan for Ritu', 0, '10:30', false, '5 nights, 3 Star, family of 6'], ['Book Bhutan permits', 0, '18:00', false, null], ['Quote for Kunal', 1, '10:00', false, null]] as [$title, $day, $time, $done, $note]) {
            $due = agency()->localTime($data->date($day)->toDateString().' '.$time);
            Task::query()->create(['title' => $title, 'note' => $note, 'kind' => 'personal', 'due_at' => $due, 'assigned_to' => $owner->id, 'created_by' => $owner->id, 'done_at' => $done ? now()->subMinutes(10) : null, 'done_by' => $done ? $owner->id : null]);
        }

        CalendarEvent::query()->create(['type' => 'employees', 'title' => 'Arjun on leave', 'starts_at' => agency()->localTime($data->date(8)->toDateString()), 'all_day' => true, 'user_id' => $data->team['arjun']->id, 'created_by' => $owner->id]);
        CalendarEvent::query()->create(['type' => 'employees', 'title' => 'Team meeting', 'description' => 'Spring departures', 'starts_at' => agency()->localTime($data->date(2)->toDateString().' 10:30'), 'ends_at' => agency()->localTime($data->date(2)->toDateString().' 11:15'), 'created_by' => $owner->id]);
    }

    private function teamChat(DemoData $data, User $owner): void
    {
        $channels = TeamChannel::query()->pluck('id', 'key');
        $say = function (string $channel, string $who, int $day, string $time, string $body, array $extra = []) use ($data, $channels) {
            $data->travel($data->at($day, $time), fn () => $this->room->post(TeamChannel::query()->findOrFail($channels[$channel]), ['body' => $body] + $extra, $data->team[$who]));
        };

        $say('marketing', 'maya', -2, '16:20', 'Facebook spend is high for the leads we got. @Arjun Lal please look at the Bhutan campaign.', ['tag' => 'urgent', 'task_for' => $data->team['arjun']->id, 'due_at' => $data->due(1, '18:00')]);
        $say('accounts', 'arjun', -2, '17:05', 'The payment link for the Nepal group is still unpaid after 3 days.', ['tag' => 'fyi', 'lead_id' => $data->leads[12]->id]);
        $say('operations', 'maya', -1, '09:40', '@Sara Iqbal check the visa papers for the Dubai family before Friday.', ['task_for' => $data->team['sara']->id, 'due_at' => $data->due(1, '18:00'), 'lead_id' => $data->leads[19]->id]);
        $say('operations', 'sara', -1, '09:55', 'Two passport copies are still missing. I have asked the family again.', ['tag' => 'fyi']);
        $say('sales', 'maya', -1, '10:12', 'The Dubai hotel for Vikram Mehta is confirmed. @Arjun Lal please send the voucher today.', ['tag' => 'urgent', 'task_for' => $data->team['arjun']->id, 'due_at' => $data->due(0, '18:00'), 'lead_id' => $data->leads[1]->id]);
        $say('sales', 'arjun', -1, '10:20', 'Voucher sent. Waiting for the Maldives transfer from the supplier.', ['tag' => 'fyi']);
        $say('sales', 'sara', -1, '11:02', 'Priya Nair wants to move Manali by one day. @Maya Kapoor can you approve?', ['tag' => 'approval', 'lead_id' => $data->leads[4]->id]);

        $direct = $this->room->directWith($owner, $data->team['arjun']);
        $data->travel($data->at(-1, '08:30'), fn () => $this->room->post($direct, ['body' => 'Good work on the Dubai group. Please keep the supplier notes on the record.'], $owner));
        $data->travel($data->at(-1, '08:41'), fn () => $this->room->post($direct, ['body' => 'Will do. The driver list for Vikram Mehta is in the trip folder.'], $data->team['arjun']));
    }

    /** Two rules that the agency wrote itself. They come last, so they look at nothing that happened before. */
    private function rules(DemoData $data, User $owner): void
    {
        $this->rules->save(new Automation, [
            'about' => 'lead', 'if' => [['is' => 'place', 'place' => 'Bhutan'], ['is' => 'people', 'count' => 6]],
            'then' => [['do' => 'label', 'label' => 'High value'], ['do' => 'tell', 'person' => $data->team['arjun']->id]],
        ], $owner);
        $this->rules->save(new Automation, [
            'about' => 'campaign', 'if' => [['is' => 'no_bookings', 'amount' => 15000, 'days' => 30]], 'then' => [['do' => 'tell', 'person' => $owner->id]],
        ], $owner);
    }
}
