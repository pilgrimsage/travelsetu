<?php

namespace Tests\Feature\Settings;

use App\Models\AiService;
use App\Models\Integration;
use App\Models\MessageTemplate;
use App\Services\Ai\AiRunner;
use App\Services\Billing\BillingDesk;
use App\Services\Connections\Connector;
use App\Services\Payments\GatewayManager;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The agency's own WhatsApp, Razorpay and mail accounts. */
class ConnectionTest extends TestCase
{
    private const KEYS = ['phone_number_id' => '1001', 'business_account_id' => '2002', 'access_token' => 'EAAG-very-secret', 'app_secret' => 'app-very-secret'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->actingAs($this->owner());
    }

    private function connect(array $data, string $provider = 'whatsapp')
    {
        return $this->post(route('settings.integrations.connect', Integration::for($provider)), $data);
    }

    public function test_testing_and_skip_are_local_and_independent_for_each_connection(): void
    {
        Http::fake();
        foreach (['email', 'whatsapp', 'razorpay'] as $provider) {
            $this->connect(['mode' => 'testing'], $provider)->assertSessionHasNoErrors();
            $this->assertTrue(Integration::for($provider)->isSandbox());
        }
        $this->assertSame('sandbox', app(GatewayManager::class)->current()[2]);
        $this->connect(['mode' => 'skip'], 'razorpay')->assertSessionHasNoErrors();
        $this->assertNull(app(GatewayManager::class)->current());
        $this->assertTrue(Integration::for('email')->isSandbox());
        $this->connect(['mode' => 'unknown'], 'email')->assertSessionHasErrors('mode');
        $this->assertTrue(Integration::for('email')->isSandbox());
        Http::assertNothingSent();
    }

    public function test_skip_stops_ai_and_keeps_the_provider_key(): void
    {
        $service = AiService::query()->where('key', 'chat')->sole();
        $service->update(['api_key' => 'test-key']);
        $data = ['rate' => 1, 'vendor' => $service->vendor, 'model' => $service->model];
        $url = route('settings.ai.update', $service);
        $this->patch($url, $data + ['mode' => 'skip'])->assertSessionHasNoErrors();
        $this->assertTrue(app(AiRunner::class)->skipped('chat'));
        $this->assertSame('test-key', $service->fresh()->api_key);
        $this->patch($url, $data + ['mode' => 'testing'])->assertSessionHasErrors('form');
        $this->patch($url, $data + ['mode' => 'testing', 'remove_key' => true])->assertSessionHasNoErrors();
        $this->assertFalse(app(AiRunner::class)->skipped('chat'));
        $this->assertFalse(app(AiRunner::class)->isLive('chat'));
        $this->patch($url, $data + ['mode' => 'production'])->assertSessionHasErrors('form');
    }

    public function test_skipped_checkout_cannot_create_an_invoice_or_activate_a_plan(): void
    {
        config(['travelsetu.billing.driver' => 'skip']);
        $billing = app(BillingDesk::class);
        $subscription = $billing->subscription();
        $count = $subscription->invoices()->count();
        try {
            $billing->checkout(agency()->plan, 'monthly', $this->owner());
            $this->fail('Checkout should be disabled.');
        } catch (\App\Exceptions\UserFacing $e) {
            $this->assertStringContainsString('switched off', $e->getMessage());
        }
        $this->assertSame($count, $subscription->invoices()->count());
        $this->assertSame($subscription->status, $subscription->fresh()->status);
    }

    private function metaSaysYes(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['id' => '1001', 'display_phone_number' => '+91 55500 10001', 'status' => 'PENDING'])]);
    }

    public function test_keys_are_tried_first_and_never_shown_again(): void
    {
        $this->metaSaysYes();
        $this->connect(self::KEYS)->assertSessionHasNoErrors();
        $card = Integration::for('whatsapp');
        $this->assertSame(['connected', 'EAAG-very-secret', '1001'], [$card->status, $card->credential('access_token'), $card->config['phone_number_id']]);
        $this->assertStringNotContainsString('very-secret', $card->getRawOriginal('credentials'));
        $this->assertArrayNotHasKey('access_token', $card->config);
        $this->get(route('settings.show', 'connections'))->assertOk()->assertDontSee('very-secret')->assertSee('1001');

        // The words we use after 24 hours go to WhatsApp for approval on the same day.
        $this->assertSame('waiting', MessageTemplate::query()->latest('id')->first()->approval);

        // Meta only passes messages on after we asked for them.
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/2002/subscribed_apps'));

        $this->connect(['access_token' => '', 'app_secret' => '', 'phone_number_id' => '1003'] + self::KEYS)->assertSessionHasNoErrors();
        $this->assertSame(['EAAG-very-secret', '1003'], [Integration::for('whatsapp')->credential('access_token'), Integration::for('whatsapp')->config['phone_number_id']]);
    }

    public function test_a_wrong_key_changes_nothing(): void
    {
        $this->practise('whatsapp');
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid OAuth access token', 'code' => 190]], 401)]);
        $this->connect(self::KEYS)->assertSessionHasErrors('form');
        $this->assertSame(['sandbox', null], [Integration::for('whatsapp')->status, Integration::for('whatsapp')->credentials]);

        $this->connect(['phone_number_id' => 'abc'] + self::KEYS)->assertSessionHasErrors('phone_number_id');
        $this->connect(['access_token' => ''] + self::KEYS)->assertSessionHasErrors('access_token');
    }

    public function test_keys_that_can_send_but_not_listen_are_not_saved(): void
    {
        Http::fake([
            'graph.facebook.com/*/me/subscribed_apps' => Http::response(['error' => ['message' => '(#200) Requires pages_manage_metadata permission', 'code' => 200]], 403),
            'graph.facebook.com/*' => Http::response(['id' => '3003', 'name' => 'Our page']),
        ]);
        $this->connect(['page_id' => '3003', 'access_token' => 'page-token', 'app_secret' => 's'], 'facebook')->assertSessionHasErrors('form');
        $this->assertStringContainsString('pages_manage_metadata', session('errors')->first('form'));
        $this->assertNull(Integration::for('facebook')->credentials);
    }

    public function test_one_number_belongs_to_one_agency(): void
    {
        $this->metaSaysYes();
        $this->connect(self::KEYS);
        $first = agency();
        $this->agency();
        $this->actingAs($this->owner());
        $this->connect(self::KEYS)->assertSessionHasErrors('form');
        $this->assertNotSame('connected', Integration::for('whatsapp')->status);

        $this->enter($first);
        $this->actingAs($this->owner())->delete(route('settings.integrations.disconnect', Integration::for('whatsapp')))->assertSessionHasNoErrors();
        $this->assertNull(Integration::for('whatsapp')->credentials, 'The keys are gone.');
    }

    public function test_the_daily_check_notices_an_expired_key_but_not_a_short_outage(): void
    {
        $this->metaSaysYes();
        $this->connect(self::KEYS);
        $connector = app(Connector::class);

        Http::swap(new Factory);
        Http::fake(['graph.facebook.com/*' => Http::sequence()->push(['error' => ['message' => 'Try later', 'code' => 2]], 503)->push(['error' => ['message' => 'Session has expired', 'code' => 190]], 401)]);
        $connector->checkAll();
        $this->assertSame('connected', Integration::for('whatsapp')->status);
        $connector->checkAll();
        $this->assertSame('error', Integration::for('whatsapp')->status);
        $this->assertNotEmpty(Integration::for('whatsapp')->last_error);
    }

    public function test_razorpay_keys_are_checked_with_razorpay(): void
    {
        Http::fake(['api.razorpay.com/*' => Http::response(['count' => 0, 'items' => []])]);
        $this->connect(['key_id' => 'rzp_test_1', 'key_secret' => 'top-secret', 'webhook_secret' => 'hook-secret'], 'razorpay')->assertSessionHasNoErrors();
        $this->get(route('settings.show', 'connections'))->assertDontSee('top-secret')->assertDontSee('hook-secret')->assertSee(Integration::for('razorpay')->webhook_key);
    }

    public function test_what_the_plan_does_not_have_cannot_be_connected(): void
    {
        $this->onPlan('starter');
        $this->connect(['practise' => true], 'razorpay')->assertSessionHasErrors('form');
        $this->connect(['practise' => true], 'instagram')->assertSessionHasErrors('form');
        $this->connect(['practise' => true], 'whatsapp')->assertSessionHasNoErrors();
        $this->assertSame('sandbox', Integration::for('whatsapp')->status);
    }

    public function test_a_platform_without_a_live_link_says_so(): void
    {
        $this->connect(['advertiser_id' => '1', 'access_token' => 'x'], 'tiktok')->assertSessionHasErrors('form');
        $this->assertNotSame('connected', Integration::for('tiktok')->status);
    }

    public function test_an_ai_key_is_kept_secret_and_belongs_to_its_provider(): void
    {
        $service = AiService::query()->where('key', 'chat')->sole();
        $service->update(['api_key' => 'sk-very-secret']);
        $this->assertStringNotContainsString('sk-very-secret', $service->fresh()->getRawOriginal('api_key'));
        $this->get(route('settings.show', 'ai'))->assertOk()->assertDontSee('sk-very-secret');

        $this->patch(route('settings.ai.update', $service), ['rate' => 1, 'vendor' => 'openai', 'model' => 'any'])->assertSessionHasErrors('form');
        $this->patch(route('settings.ai.update', $service), ['rate' => 1, 'vendor' => 'nobody', 'model' => 'any'])->assertSessionHasErrors('vendor');
        $this->patch(route('settings.ai.update', $service), ['rate' => 1, 'vendor' => 'anthropic', 'model' => $service->model, 'remove_key' => true])->assertSessionHasNoErrors();
        $this->assertNull($service->fresh()->api_key);
    }
}
