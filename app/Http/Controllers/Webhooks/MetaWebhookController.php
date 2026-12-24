<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\HandleMetaEvent;
use App\Models\Integration;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * What happens on WhatsApp, Messenger and Instagram, and in the lead forms of
 * Facebook and Instagram ads.
 *
 * An agency that connects with its own Meta app gets its own address, and its
 * own app secret signs the events. The address without a key is for a Meta app
 * of TravelSetu itself. There the number or page id tells whose event it is.
 *
 * Docs: https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/create-webhook-endpoint
 */
class MetaWebhookController extends Controller
{
    /** What Meta calls it, and what we call it. */
    private const OBJECTS = ['whatsapp_business_account' => 'whatsapp', 'page' => 'facebook', 'instagram' => 'instagram'];

    /** The field the id of an account is saved in. */
    private const IDS = ['whatsapp' => 'business_account_id', 'facebook' => 'page_id', 'instagram' => 'account_id', 'meta_ads' => 'page_id'];

    public function __construct(private readonly TenantContext $context) {}

    /** Meta calls this once, when the address is typed into the app. */
    public function verify(Request $request, ?string $key = null): Response
    {
        $token = $key === null ? config('travelsetu.meta.verify_token') : $this->own($key)->webhookToken();
        abort_unless(filled($token) && $request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'))->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request, ?string $key = null): JsonResponse
    {
        $own = $key === null ? null : $this->own($key);
        $secret = $own ? $own->credential('app_secret') : config('travelsetu.meta.app_secret');
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), (string) $secret);
        abort_unless(filled($secret) && hash_equals($expected, (string) $request->header('X-Hub-Signature-256')), 401);

        $object = self::OBJECTS[$request->input('object')] ?? null;
        foreach ($object === null ? [] : $request->input('entry', []) as $entry) {
            foreach ($object === 'whatsapp' ? $this->whatsappEvents($entry) : $this->pageEvents($object, $entry) as [$provider, $eventId, $event, $number]) {
                $integration = $number !== null ? $this->find($own, $provider, 'phone_number_id', $number) : $this->find($own, $provider, self::IDS[$provider], (string) ($entry['id'] ?? ''));
                $integration && $this->context->run($integration->agency_id, function () use ($integration, $provider, $eventId, $event) {
                    $integration->webhookArrived();
                    HandleMetaEvent::dispatch($provider, $eventId, $event);
                });
            }
        }
        $own && $this->context->run($own->agency_id, fn () => $own->webhookArrived());

        return response()->json(['ok' => true]);
    }

    /** @return iterable<array{0: string, 1: string, 2: array, 3: ?string}> whose it is, the event's id, the event, and the phone number id it is for */
    private function whatsappEvents(array $entry): iterable
    {
        foreach ($entry['changes'] ?? [] as $change) {
            if (($change['field'] ?? null) === 'messages') {
                yield ['whatsapp', $this->whatsappKey($change['value']), $change['value'], (string) ($change['value']['metadata']['phone_number_id'] ?? '')];
            } elseif (($change['field'] ?? null) === 'message_template_status_update') {
                yield ['whatsapp', sha1(json_encode([$change['value'], $entry['time'] ?? null])), $change['value'], null];
            }
        }
    }

    private function pageEvents(string $provider, array $entry): iterable
    {
        foreach ($entry['messaging'] ?? [] as $event) {
            yield [$provider, $event['message']['mid'] ?? sha1((string) json_encode($event)), $event, null];
        }
        foreach ($entry['changes'] ?? [] as $change) {
            // Somebody filled in the form of an ad.
            if (($change['field'] ?? null) === 'leadgen' && isset($change['value']['leadgen_id'])) {
                yield ['meta_ads', "form:{$change['value']['leadgen_id']}", $change['value'], null];
            }
        }
    }

    private function own(string $key): Integration
    {
        return $this->context->system(fn () => Integration::query()->whereIn('provider', array_keys(self::IDS))->where('webhook_key', $key)->firstOrFail());
    }

    /**
     * The connection an event is for. A key that has just expired can't send,
     * but what travellers write still has to reach the inbox.
     *
     * A Meta app has one address for everything about a page, so news for
     * Messenger may arrive at the address of the ads and the other way round.
     */
    private function find(?Integration $own, string $provider, string $field, string $id): ?Integration
    {
        if ($id === '') {
            return null;
        }

        return $this->context->system(
            fn () => Integration::query()->linked()->where('provider', $provider)->where("config->{$field}", $id)->when($own, fn ($q) => $q->where('agency_id', $own->agency_id))->latest('checked_at')->get()
                ->first(fn (Integration $integration) => $own === null || $integration->credential('app_secret') === $own->credential('app_secret')),
        );
    }

    private function whatsappKey(array $value): string
    {
        $ids = array_merge(array_column($value['messages'] ?? [], 'id'), array_map(fn ($s) => $s['id'].':'.$s['status'], $value['statuses'] ?? []));

        return count($ids) === 1 ? $ids[0] : sha1(implode('|', $ids));
    }
}
