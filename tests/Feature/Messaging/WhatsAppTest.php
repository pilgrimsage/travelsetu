<?php

namespace Tests\Feature\Messaging;

use App\Models\Agency;
use App\Models\Conversation;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\Message;
use App\Services\Messaging\Outbox;
use App\Services\Messaging\UpdateWording;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Messages that come from WhatsApp and go back to it, with Meta's servers played by a fake. */
class WhatsAppTest extends TestCase
{
    private const NUMBER = '100200300';

    protected function setUp(): void
    {
        parent::setUp();
        config(['travelsetu.meta.app_secret' => 'app-secret', 'travelsetu.meta.verify_token' => 'verify-me']);
        $this->agency();
        $this->connect(self::NUMBER);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']], 'id' => '1'])]);
    }

    private function connect(string $number): void
    {
        Integration::query()->where('provider', 'whatsapp')->first()->update([
            'status' => 'connected', 'checked_at' => now(), 'credentials' => ['phone_number_id' => $number, 'business_account_id' => 'waba-1', 'access_token' => 'token-1'], 'config' => ['phone_number_id' => $number, 'business_account_id' => 'waba-1'],
        ]);
    }

    private function event(array $value, string $number = self::NUMBER): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['id' => 'waba-1', 'changes' => [['field' => 'messages', 'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => $number]] + $value]]]]];
    }

    private function text(string $body, string $id = 'wamid.1', string $from = '915550041001'): array
    {
        return ['contacts' => [['wa_id' => $from, 'profile' => ['name' => 'Ritu Agarwal']]], 'messages' => [['from' => $from, 'id' => $id, 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => $body]]]];
    }

    private function deliver(array $event, ?string $secret = 'app-secret'): TestResponse
    {
        $body = json_encode($event);

        return $this->call('POST', '/webhooks/meta', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, (string) $secret)], content: $body);
    }

    public function test_meta_can_verify_the_address(): void
    {
        $this->get('/webhooks/meta?hub_mode=subscribe&hub_verify_token=verify-me&hub_challenge=12345')->assertOk()->assertContent('12345');
        $this->get('/webhooks/meta?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=12345')->assertForbidden();
    }

    public function test_an_event_without_the_right_signature_is_refused(): void
    {
        $this->deliver($this->event($this->text('Hello')), 'someone-else')->assertUnauthorized();
        config(['travelsetu.meta.app_secret' => null]);
        $this->deliver($this->event($this->text('Hello')), null)->assertUnauthorized();

        $this->assertSame(0, Message::query()->count());
    }

    public function test_a_first_message_becomes_a_lead_with_a_chat(): void
    {
        $this->deliver($this->event($this->text('Hi, Bhutan for 2 people in April?')))->assertOk();

        $lead = Lead::query()->sole();
        $this->assertSame(['Ritu Agarwal', '915550041001', 'whatsapp', 'Bhutan'], [$lead->name, $lead->phone_norm, $lead->channel->value, $lead->destination]);
        $this->assertSame('Hi, Bhutan for 2 people in April?', $lead->conversations()->sole()->messages()->where('direction', 'in')->sole()->body);
    }

    public function test_the_same_event_twice_is_one_message(): void
    {
        $this->deliver($this->event($this->text('Hello')));
        $this->deliver($this->event($this->text('Hello')));

        $this->assertSame(1, Message::query()->where('direction', 'in')->count());
    }

    public function test_a_message_goes_to_the_agency_that_owns_the_number(): void
    {
        $first = agency();
        $second = $this->agency();
        $this->connect('999888777');
        $this->deliver($this->event($this->text('For the second agency'), '999888777'))->assertOk();

        $this->assertSame(1, Lead::query()->count());
        $this->inside($first, fn () => $this->assertSame(0, Lead::query()->count()));
        $this->assertTrue($second->is(Agency::query()->find(Lead::query()->value('agency_id'))));
    }

    public function test_an_event_for_an_unknown_number_is_ignored(): void
    {
        $this->deliver($this->event($this->text('Hello'), '000'))->assertOk();

        $this->assertSame(0, Lead::query()->count());
    }

    public function test_ticks_only_move_forward(): void
    {
        $lead = $this->lead(['phone' => '+91 55500 41001']);
        $chat = $lead->conversations()->first();
        $chat->update(['last_inbound_at' => now()]);
        $message = app(Outbox::class)->send($chat, 'Your plan is ready.', 'user', $this->owner())->fresh();
        $this->assertSame(['sent', 'wamid.out'], [$message->status, $message->provider_message_id]);

        $tick = fn (string $status) => $this->deliver($this->event(['statuses' => [['id' => 'wamid.out', 'status' => $status, 'timestamp' => (string) now()->timestamp]]]));
        $tick('read');
        $tick('delivered');
        $this->assertSame('read', $message->fresh()->status);
    }

    public function test_the_text_reaches_metas_server_with_the_agencys_own_token(): void
    {
        $chat = $this->lead(['phone' => '+91 55500 41001'])->conversations()->first();
        $chat->update(['last_inbound_at' => now()]);
        app(Outbox::class)->send($chat, 'Your plan is ready.', 'user', $this->owner());

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/'.self::NUMBER.'/messages') && $request->hasHeader('Authorization', 'Bearer token-1')
            && $request['to'] === '+915550041001' && $request['text']['body'] === 'Your plan is ready.');
    }

    public function test_after_a_day_only_wording_that_meta_approved_goes_out(): void
    {
        $chat = $this->lead(['phone' => '+91 55500 41001'])->conversations()->first();
        $chat->update(['last_inbound_at' => now()->subHours(30)]);
        $template = app(UpdateWording::class)->submit($this->owner());
        $this->assertSame('waiting', $template->approval);

        [$message, $reason] = app(Outbox::class)->reach($chat->lead, 'Your balance is due on Friday.');
        $this->assertNull($message);
        $this->assertStringContainsString('more than 24 hours', $reason);

        $this->deliver(['object' => 'whatsapp_business_account', 'entry' => [['id' => 'waba-1', 'time' => now()->timestamp, 'changes' => [['field' => 'message_template_status_update', 'value' => [
            'event' => 'APPROVED', 'message_template_id' => (int) $template->external_id, 'message_template_name' => $template->name, 'message_template_language' => 'en',
        ]]]]]])->assertOk();
        $this->assertSame('approved', $template->fresh()->approval);

        [$message] = app(Outbox::class)->reach($chat->lead->fresh(), "Hi Priya, your balance is due on Friday.\n\nPay here: https://example.com");
        $this->assertSame('Hello Priya, this is '.agency()->name.' about your trip. Your balance is due on Friday. Pay here: https://example.com Reply here if you have a question.', $message->body);
        Http::assertSent(fn (Request $request) => ($request['type'] ?? '') === 'template' && $request['template']['name'] === $template->name);
    }

    public function test_a_refused_message_shows_why(): void
    {
        Http::swap(new Factory);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Recipient phone number not in allowed list']], 400)]);
        $chat = $this->lead(['phone' => '+91 55500 41001'])->conversations()->first();
        $chat->update(['last_inbound_at' => now()]);

        $message = app(Outbox::class)->send($chat, 'Hello', 'user', $this->owner())->fresh();
        $this->assertSame('failed', $message->status);
        $this->assertStringContainsString('Recipient phone number not in allowed list', $message->error);
    }

    public function test_messenger_and_instagram_use_the_same_address(): void
    {
        Integration::query()->where('provider', 'instagram')->first()->update(['status' => 'connected', 'checked_at' => now(), 'credentials' => ['account_id' => 'ig-1', 'access_token' => 't'], 'config' => ['account_id' => 'ig-1']]);
        $this->deliver(['object' => 'instagram', 'entry' => [['id' => 'ig-1', 'messaging' => [['sender' => ['id' => '555'], 'recipient' => ['id' => 'ig-1'], 'timestamp' => 1, 'message' => ['mid' => 'm1', 'text' => 'Love your reels, how much is Bali?']]]]]])->assertOk();

        $this->assertSame('instagram', Conversation::query()->sole()->channel->value);
        $this->assertSame('Bali', Lead::query()->sole()->destination);
    }
}
