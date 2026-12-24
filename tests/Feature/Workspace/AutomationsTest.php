<?php

namespace Tests\Feature\Workspace;

use App\Ai\Agents\InboxWriter;
use App\Enums\Channel;
use App\Enums\InvoiceStatus;
use App\Enums\TripStatus;
use App\Mail\NoticeMail;
use App\Models\AiService;
use App\Models\Appointment;
use App\Models\Automation;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Review;
use App\Models\Trip;
use App\Models\User;
use App\Services\AfterSales\Reviews;
use App\Services\Automation\ScheduledWork;
use App\Services\Itineraries\ItineraryBuilder;
use App\Services\Marketing\Audiences;
use App\Services\Messaging\ChannelManager;
use App\Services\Messaging\Inbound;
use App\Services\Messaging\Outbox;
use App\Services\Notifications\NotificationCenter;
use App\Services\Payments\Cashier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Every switch in Settings, Automations: what sets it off, what happens then,
 * that it happens once, and that nothing happens when it is off.
 */
class AutomationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->agency('scale');
        $this->practise('whatsapp', 'email', 'razorpay');
    }

    private function off(string $key): void
    {
        Automation::query()->where('key', $key)->update(['enabled' => false]);
    }

    private function runs(string $key): int
    {
        return (int) Automation::query()->where('key', $key)->value('runs');
    }

    /** The hourly work at this local time. The cache is what says that a day's work was done. */
    private function hourly(string $local): void
    {
        $this->travelTo(agency()->localTime($local));
        app(ScheduledWork::class)->hourly();
    }

    /** @return array<int, string> what we wrote to travellers, the newest first */
    private function sent(): array
    {
        return Message::query()->where('direction', 'out')->latest('id')->pluck('body')->all();
    }

    /** Emails to our own people with these words in them. The plan sends some of its own. */
    private function mails(string $words): Collection
    {
        return Mail::queued(NoticeMail::class, fn (NoticeMail $mail) => str_contains(html_entity_decode($mail->render()), $words));
    }

    private function forget(): void
    {
        Message::query()->delete();
    }

    /** A trip whose advance is paid, so it is being prepared. */
    private function trip(array $data = [], ?Lead $lead = null): Trip
    {
        $trip = $this->bookedTrip($data, $lead);
        app(Cashier::class)->record($trip->invoices()->where('kind', 'advance')->sole(), 25200, 'upi');
        $trip->refresh()->update(['owner_id' => $this->member()->id]);

        return $trip->fresh();
    }

    public function test_every_automation_has_a_test_here(): void
    {
        $here = file_get_contents(__FILE__).file_get_contents(base_path('tests/Feature/Ads/AdRulesTest.php')).file_get_contents(base_path('tests/Feature/Ads/MetaLeadTest.php'));
        foreach (array_column(config('travelsetu.automations'), 'key') as $key) {
            $this->assertStringContainsString("'{$key}'", $here);
        }
    }

    public function test_first_reply_and_offer_call(): void
    {
        app(ChannelManager::class)->setAutoReply(Channel::WhatsApp, true);
        AiService::query()->where('key', 'chat')->first()->update(['api_key' => 'test-key', 'enabled' => true]);
        $prompts = [];
        InboxWriter::fake(function (string $prompt) use (&$prompts) {
            $prompts[] = $prompt;

            return ['reply' => 'Lovely. Which dates suit you?', 'needs_human' => false, 'reason' => '', 'details' => []];
        });
        $write = fn (string $phone, string $text) => app(Inbound::class)->receive(Channel::WhatsApp, $phone, 'Ritu Agarwal', $text);

        $write('915550041001', 'Hello, a trip to Bhutan please');
        $this->assertSame(['Lovely. Which dates suit you?'], $this->sent());
        $this->assertSame([1, 0], [$this->runs('first_reply'), $this->runs('offer_call')]);

        // A dear trip: AI may offer three free times from the calendar, once.
        Lead::query()->sole()->update(['budget_per_person' => 150000, 'adults' => 2]);
        $write('915550041001', 'We are two and want the best hotels');
        $this->assertSame(1, $this->runs('offer_call'));
        $this->assertMatchesRegularExpression('/\b(Mon|Tue|Wed|Thu|Fri|Sat|Sun) \d+ Feb, \d+:\d\d [AP]M/', end($prompts));
        $write('915550041001', 'Any news?');
        $this->assertSame(1, $this->runs('offer_call'));

        $this->off('first_reply');
        $this->forget();
        $write('915550041002', 'Hello');
        $this->assertSame([], $this->sent());
    }

    public function test_no_call_is_offered_when_that_is_off(): void
    {
        $this->off('offer_call');
        app(ChannelManager::class)->setAutoReply(Channel::WhatsApp, true);
        AiService::query()->where('key', 'chat')->first()->update(['api_key' => 'test-key', 'enabled' => true]);
        InboxWriter::fake(fn () => ['reply' => 'Lovely.', 'needs_human' => false, 'reason' => '', 'details' => []]);
        app(Inbound::class)->receive(Channel::WhatsApp, '915550041001', 'Ritu Agarwal', 'Hello');
        Lead::query()->sole()->update(['budget_per_person' => 150000, 'adults' => 2]);
        app(Inbound::class)->receive(Channel::WhatsApp, '915550041001', 'Ritu Agarwal', 'We are two');
        $this->assertSame([2, 0], [$this->runs('first_reply'), $this->runs('offer_call')]);
    }

    public function test_follow_up_ladder(): void
    {
        $lead = $this->lead();
        $this->travelTo(agency()->localTime('2027-02-10 11:00'));
        $this->actingAs($this->owner())->post(route('inbox.send', app(Outbox::class)->open($lead, Channel::WhatsApp)), ['body' => 'Here are my ideas'])->assertRedirect()->assertSessionHasNoErrors();
        $this->travelTo(agency()->localTime('2027-02-10 18:30'));
        app(ScheduledWork::class)->everyFiveMinutes();
        $this->assertCount(2, $this->sent());
        $this->assertSame(1, $this->runs('follow_up_ladder'));

        $this->off('follow_up_ladder');
        $this->travelTo(agency()->localTime('2027-02-12 12:00'));
        app(ScheduledWork::class)->everyFiveMinutes();
        $this->assertCount(2, $this->sent());
    }

    public function test_appointment_reminder(): void
    {
        $lead = $this->lead();
        $make = fn () => Appointment::query()->create(['lead_id' => $lead->id, 'customer_id' => $lead->customer_id, 'user_id' => $this->owner()->id, 'kind' => 'call', 'title' => 'Bhutan plan', 'starts_at' => '2027-02-11 07:00:00', 'ends_at' => '2027-02-11 07:30:00', 'status' => 'confirmed']);
        $make();
        $run = function (string $at) {
            $this->travelTo($at);
            app(ScheduledWork::class)->everyFiveMinutes();
        };
        $run('2027-02-10 06:30:00');
        $this->assertCount(0, $this->sent());
        $run('2027-02-10 07:05:00');
        $run('2027-02-10 07:10:00');
        $this->assertCount(1, $this->sent());
        $run('2027-02-11 06:05:00');
        $this->assertCount(2, $this->sent());
        $this->assertSame(2, $this->runs('appointment_reminder'));

        $this->off('appointment_reminder');
        $make();
        $run('2027-02-11 06:10:00');
        $this->assertCount(2, $this->sent());
    }

    public function test_quote_unopened(): void
    {
        $lead = $this->lead();
        $builder = app(ItineraryBuilder::class);
        $builder->send($this->draftFor($lead), Channel::WhatsApp, null, $this->owner());
        $this->forget();
        $this->hourly('2027-02-12 10:05');
        $this->assertCount(0, $this->sent(), 'Not two days yet.');
        $this->hourly('2027-02-12 13:05');
        $this->hourly('2027-02-12 14:05');
        $this->assertCount(1, $this->sent());
        $this->assertStringContainsString('did my Bhutan plan reach you?', $this->sent()[0]);
        $this->assertSame([true, 'Nobody has opened the quote in 2 days.', 1], [$lead->refresh()->needs_human, $lead->needs_human_reason, $this->runs('quote_unopened')]);

        $this->off('quote_unopened');
        $builder->send($this->draftFor($this->lead()), Channel::WhatsApp, null, $this->owner());
        $this->forget();
        $this->hourly('2027-02-15 13:05');
        $this->assertCount(0, array_filter($this->sent(), fn (string $text) => str_contains($text, 'reach you?')));
    }

    public function test_advance_link_and_advance_receipt(): void
    {
        $trip = $this->bookedTrip();
        $this->assertStringContainsString(route('public.pay', $trip->invoices()->where('kind', 'advance')->sole()->token), $this->sent()[0]);
        app(Cashier::class)->record($trip->invoices()->where('kind', 'advance')->sole(), 25200, 'upi');
        $this->assertStringContainsString('Your booking is confirmed', $this->sent()[0]);
        $this->assertCount(1, Message::query()->latest('id')->first()->attachments, 'The voucher goes with it.');
        $this->assertSame([1, 1], [$this->runs('advance_link'), $this->runs('advance_receipt')]);

        $this->off('advance_link');
        $this->off('advance_receipt');
        $this->forget();
        $trip = $this->bookedTrip();
        app(Cashier::class)->record($trip->invoices()->where('kind', 'advance')->sole(), 25200, 'upi');
        $this->assertSame([], $this->sent());
    }

    public function test_balance_reminder(): void
    {
        $trip = $this->trip(['balance_due_on' => '2027-03-20']);
        $balance = fn () => Invoice::query()->where('kind', 'balance')->where('trip_id', $trip->id)->sole();
        $this->assertSame(InvoiceStatus::Draft, $balance()->status, 'Nobody has sent it.');
        $this->forget();
        $this->hourly('2027-03-12 10:05');
        $this->assertSame([], $this->sent());
        // The server was down on the 13th.
        $this->hourly('2027-03-14 10:05');
        $this->hourly('2027-03-15 10:05');
        $this->assertCount(1, $this->sent());
        $this->assertStringContainsString(route('public.pay', $balance()->token), $this->sent()[0]);
        $this->assertSame(InvoiceStatus::Sent, $balance()->status);
        $this->hourly('2027-03-17 10:05');
        $this->assertSame([2, 2], [count($this->sent()), $this->runs('balance_reminder')]);

        // Booked five days before the balance is due: only the last reminder makes sense.
        $this->travelTo(agency()->localTime('2027-03-15 12:00'));
        $this->trip(['balance_due_on' => '2027-03-20']);
        $this->forget();
        $this->hourly('2027-03-16 10:05');
        $this->assertSame([], $this->sent());

        $this->off('balance_reminder');
        $this->hourly('2027-03-18 10:05');
        $this->assertSame([], $this->sent());
    }

    public function test_supplier_alert(): void
    {
        $trip = $this->trip();
        $trip->items()->delete();
        $trip->items()->create(['kind' => 'hotel', 'name' => 'Hotel Druk, 5 nights', 'vendor' => 'Druk Hotels', 'status' => 'requested']);
        $trip->items()->create(['kind' => 'transport', 'name' => 'Private car', 'status' => 'pending']);
        $trip->items()->create(['kind' => 'activity', 'name' => 'Guide', 'status' => 'confirmed']);
        $this->hourly('2027-03-29 08:05');
        $this->assertCount(0, $this->mails('not booked yet'));
        $this->hourly('2027-03-30 08:05');
        $this->hourly('2027-03-31 08:05');
        $mail = $this->mails('2 things not booked yet for Priya Nair')->sole();
        $this->assertTrue($mail->hasTo($trip->owner->email));
        $this->assertStringContainsString('Hotel Druk, 5 nights (Druk Hotels), asked but not confirmed', $mail->render());
        $this->assertStringContainsString('Private car, not asked yet', $mail->render());
        $this->assertStringNotContainsString('Guide', $mail->render());
        // It comes back a week later while something is open.
        $this->hourly('2027-04-06 08:05');
        $this->assertCount(2, $this->mails('not booked yet'));
        $this->assertSame(2, $this->runs('supplier_alert'));
        $trip->items()->update(['status' => 'confirmed']);
        $this->hourly('2027-04-13 08:05');
        $this->assertCount(2, $this->mails('not booked yet'));

        $this->off('supplier_alert');
        $trip->items()->update(['status' => 'pending']);
        $this->hourly('2027-04-14 08:05');
        $this->assertCount(2, $this->mails('not booked yet'));
    }

    public function test_document_request(): void
    {
        $this->trip();
        $this->forget();
        $this->hourly('2027-04-04 10:05');
        $this->assertSame([], $this->sent());
        $this->hourly('2027-04-05 10:05');
        $this->hourly('2027-04-06 10:05');
        $this->assertCount(1, $this->sent());
        $this->assertStringContainsString('we still need', $this->sent()[0]);
        $this->assertSame(1, $this->runs('document_request'));

        $this->off('document_request');
        $this->trip();
        $this->forget();
        $this->hourly('2027-04-07 10:05');
        $this->assertSame([], $this->sent());
    }

    public function test_pack_approval(): void
    {
        $trip = $this->trip();
        $trip->items()->update(['status' => 'confirmed']);
        $this->hourly('2027-04-16 08:05');
        $this->assertCount(0, $this->mails('Approve the travel papers'));
        // Whoever looked after the trip has left, so the owner hears it.
        User::query()->whereKey($trip->owner_id)->update(['is_active' => false]);
        $this->hourly('2027-04-17 08:05');
        $this->hourly('2027-04-18 08:05');
        $this->assertTrue($this->mails('Approve the travel papers for Priya Nair')->sole()->hasTo($this->owner()->email));
        $this->assertSame(1, $this->runs('pack_approval'));

        $this->off('pack_approval');
        $this->trip();
        $this->hourly('2027-04-19 08:05');
        $this->assertCount(1, $this->mails('Approve the travel papers'));
    }

    public function test_departure_wish(): void
    {
        $this->trip();
        $this->forget();
        $this->off('document_request');
        $this->hourly('2027-04-20 07:05');
        $this->assertSame([], $this->sent(), 'This one is off from the start.');
        Automation::query()->where('key', 'departure_wish')->update(['enabled' => true]);
        Cache::flush();
        $this->hourly('2027-04-20 08:05');
        $this->hourly('2027-04-20 09:05');
        $this->assertCount(1, $this->sent());
        $this->assertStringContainsString('Have a wonderful trip, Priya!', $this->sent()[0]);
    }

    public function test_review_request_and_low_rating_private(): void
    {
        $trip = $this->trip();
        $trip->update(['status' => TripStatus::Completed]);
        $this->forget();
        $this->off('document_request');
        $this->hourly('2027-04-26 10:05');
        $this->assertSame([], array_filter($this->sent(), fn (string $text) => str_contains($text, 'How was it? It takes one minute')));
        $this->hourly('2027-04-27 10:05');
        $this->hourly('2027-04-28 10:05');
        $this->assertCount(1, array_filter($this->sent(), fn (string $text) => str_contains($text, 'How was it? It takes one minute')));
        $this->assertSame(1, $this->runs('review_request'));

        app(Reviews::class)->submit(Review::query()->sole(), 2, 'The car was late', false);
        $this->assertSame([true, 1], [Review::query()->sole()->is_private, $this->runs('low_rating_private')]);
    }

    public function test_retarget_quiet_and_repeat_audience(): void
    {
        $people = fn (string $group) => app(Audiences::class)->people($group)->count();
        $this->off('follow_up_ladder');
        $lead = $this->lead();
        app(Outbox::class)->reach($lead, 'Here are my ideas');
        $this->hourly('2027-02-17 01:05');
        $this->assertSame(0, $people('quiet'));
        $this->hourly('2027-02-18 01:05');
        $this->assertSame([1, ['retarget'], 1], [$people('quiet'), $lead->fresh()->labels, $this->runs('retarget_quiet')]);
        // They write again, so no ad has to win them back.
        app(Inbound::class)->receive(Channel::WhatsApp, $lead->phone_norm, 'Priya Nair', 'Sorry, I was away');
        $this->assertSame(0, $people('quiet'));

        $trip = $this->trip();
        $trip->update(['status' => TripStatus::Completed]);
        $this->hourly('2027-05-26 01:05');
        $this->assertSame(0, $people('came_home'), 'This one is off from the start.');
        Automation::query()->where('key', 'repeat_audience')->update(['enabled' => true]);
        $this->hourly('2027-05-27 01:05');
        $this->assertSame([1, 1], [$people('came_home'), $this->runs('repeat_audience')]);
    }

    public function test_one_traveller_without_a_phone_does_not_stop_the_others(): void
    {
        $lost = $this->trip(lead: $this->lead(['name' => 'Asha Sen']));
        foreach ([$lost->lead, $lost->customer] as $person) {
            $person->conversations()->delete();
            $person->update(['phone' => null, 'email' => null]);
        }
        $this->trip(lead: $this->lead(['name' => 'Karan Shah']));
        $this->forget();
        $this->hourly('2027-04-05 10:05');
        $this->assertCount(1, $this->sent());
        $this->assertStringContainsString('Hi Karan', $this->sent()[0]);

        // Somebody hears about the one that did not go out.
        $bell = fn () => app(NotificationCenter::class)->for($this->owner())->where('title', 'A message could not go out')->values();
        $this->assertCount(1, $bell());
        $this->assertSame(['The request for documents to Asha Sen could not go out. There is no phone number or email for Asha Sen.', route('leads.show', $lost->lead_id)], [$bell()[0]['text'], $bell()[0]['url']]);

        // The next day it is tried again, now with a number.
        $this->hourly('2027-04-05 11:05');
        $lost->lead->update(['phone' => '+91 55500 77777']);
        $this->hourly('2027-04-06 10:05');
        $this->assertCount(2, $this->sent());
        $this->assertCount(0, $bell());
    }

    public function test_a_payment_link_or_a_receipt_that_could_not_go_out_is_told(): void
    {
        $lead = $this->lead(['name' => 'Asha Sen', 'email' => null]);
        $lead->conversations()->delete();
        $lead->update(['phone' => null]);
        $this->actingAs($this->owner())->post(route('leads.confirm', $lead), ['title' => 'Bhutan', 'starts_on' => '2027-04-20', 'nights' => 5, 'adults' => 2, 'total' => 84000, 'advance' => 25200])
            ->assertRedirect()->assertSessionHas('success', "Booking {$lead->trips()->sole()->ref} was made. The payment link for Asha Sen could not go out. There is no phone number or email for Asha Sen.");
        $advance = $lead->invoices()->where('kind', 'advance')->sole();
        $this->assertSame(InvoiceStatus::Sent, $advance->status, 'Somebody can hand over the link.');
        app(Cashier::class)->record($advance, 25200, 'cash');
        $texts = app(NotificationCenter::class)->for($this->owner())->where('title', 'A message could not go out')->pluck('text')->all();
        $this->assertSame(['The payment link for Asha Sen could not go out. There is no phone number or email for Asha Sen.', 'The receipt for Asha Sen could not go out. There is no phone number or email for Asha Sen.'], collect($texts)->sort()->values()->all());
        $this->assertSame([0, 0], [$this->runs('advance_link'), $this->runs('advance_receipt')]);
    }

    public function test_the_words_follow_the_days_chosen_in_settings(): void
    {
        $words = fn (string $key) => Automation::query()->where('key', $key)->sole()->words('when');
        $this->assertSame(['24 hours and 1 hour before an appointment', '7 days and 3 days before a payment is due'], [$words('appointment_reminder'), $words('balance_reminder')]);
        agency()->putSettings(['payments' => ['reminder_days' => [10, 5, 1]]]);
        $this->assertSame('10 days, 5 days and 1 day before a payment is due', $words('balance_reminder'));
        $this->assertSame('A quote sits unopened for 48 hours', $words('quote_unopened'));
    }
}
