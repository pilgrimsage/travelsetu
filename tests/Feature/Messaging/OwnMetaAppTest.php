<?php

namespace Tests\Feature\Messaging;

use App\Models\Integration;
use App\Models\Lead;
use App\Models\Message;
use App\Services\Connections\Connector;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** An agency that connects with a Meta app of its own has its own address and its own secret. */
class OwnMetaAppTest extends TestCase
{
    private const KEYS = ['phone_number_id' => '1001', 'business_account_id' => '2002', 'access_token' => 'token-1', 'app_secret' => 'their-app-secret'];

    private Integration $whatsapp;

    protected function setUp(): void
    {
        parent::setUp();
        config(['travelsetu.meta.app_secret' => 'our-app-secret', 'travelsetu.meta.verify_token' => 'our-word']);
        $this->agency();
        Http::fake(['graph.facebook.com/*' => Http::response(['id' => '1001', 'success' => true])]);
        $this->whatsapp = Integration::for('whatsapp');
        app(Connector::class)->connect($this->whatsapp, self::KEYS, $this->owner());
    }

    private function deliver(string $secret = self::KEYS['app_secret'], string $number = '1001', ?string $key = null): TestResponse
    {
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '2002', 'changes' => [['field' => 'messages', 'value' => [
            'metadata' => ['phone_number_id' => $number], 'contacts' => [['wa_id' => '915550041001', 'profile' => ['name' => 'Ritu Agarwal']]],
            'messages' => [['from' => '915550041001', 'id' => 'wamid.1', 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => 'Hi, Bhutan for 2?']]],
        ]]]]]]);

        return $this->call('POST', '/webhooks/meta/'.($key ?? $this->whatsapp->webhook_key), server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret)], content: $body);
    }

    private function card(): array
    {
        return app(Connector::class)->card($this->whatsapp->fresh());
    }

    public function test_meta_accepts_the_address_with_the_word_from_the_card(): void
    {
        $webhook = $this->card()['webhook'];
        $this->assertSame(route('webhooks.meta', $this->whatsapp->webhook_key), $webhook['url']);

        $this->get($webhook['url']."?hub_mode=subscribe&hub_verify_token={$webhook['token']}&hub_challenge=777")->assertOk()->assertContent('777');
        $this->get("{$webhook['url']}?hub_mode=subscribe&hub_verify_token=our-word&hub_challenge=777")->assertForbidden();
        $this->get('/webhooks/meta/no-such-key?hub_mode=subscribe&hub_verify_token=x&hub_challenge=777')->assertNotFound();
    }

    public function test_a_message_signed_with_their_own_secret_reaches_the_inbox(): void
    {
        $this->assertNull($this->card()['webhook']['arrived_at'], 'The card still asks for the last step.');
        $this->deliver('our-app-secret')->assertUnauthorized();
        $this->deliver('')->assertUnauthorized();
        $this->assertSame(0, Message::query()->count());

        $this->deliver()->assertOk();
        $this->assertSame('Ritu Agarwal', Lead::query()->sole()->name);
        $this->assertNotNull($this->card()['webhook']['arrived_at']);
    }

    public function test_their_secret_opens_nothing_of_another_agency(): void
    {
        $first = agency();
        $this->agency();
        $other = Integration::for('whatsapp');
        app(Connector::class)->connect($other, ['phone_number_id' => '9009', 'business_account_id' => '9008', 'app_secret' => 'another-secret'] + self::KEYS, $this->owner());

        // Signed well, but about a number that is not theirs.
        $this->deliver(number: '9009')->assertOk();
        // Someone else's address with their own secret.
        $this->deliver(number: '9009', key: $other->webhook_key)->assertUnauthorized();
        $this->assertSame([0, 0], [Lead::query()->count(), $this->inside($first, fn () => Lead::query()->count())]);
    }

    public function test_messages_still_arrive_while_the_key_has_expired(): void
    {
        $this->whatsapp->update(['status' => 'error', 'last_error' => 'Session has expired']);
        $this->deliver()->assertOk();
        $this->assertSame(1, Lead::query()->count());

        app(Connector::class)->disconnect($this->whatsapp, $this->owner());
        $this->deliver()->assertUnauthorized();
    }

    public function test_a_new_app_has_to_be_told_the_address_again(): void
    {
        $this->deliver();
        app(Connector::class)->connect($this->whatsapp->fresh(), ['access_token' => 'token-2', 'app_secret' => ''] + self::KEYS, $this->owner());
        $this->assertNotNull($this->card()['webhook']['arrived_at'], 'Only the token is new.');

        app(Connector::class)->connect($this->whatsapp->fresh(), ['app_secret' => 'a-new-app'] + self::KEYS, $this->owner());
        $this->assertNull($this->card()['webhook']['arrived_at']);
    }
}
