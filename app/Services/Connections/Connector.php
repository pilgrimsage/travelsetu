<?php

namespace App\Services\Connections;

use App\Exceptions\UserFacing;
use App\Jobs\SyncAds;
use App\Models\Integration;
use App\Models\User;
use App\Services\Activity;
use App\Services\Ads\AdDesk;
use App\Services\Ads\AdFailed;
use App\Services\Ads\AdPlatforms;
use App\Services\Messaging\ChannelManager;
use App\Services\Messaging\SendFailed;
use App\Services\Messaging\UpdateWording;
use App\Services\Payments\GatewayManager;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Arr;

/**
 * Connects the agency's own accounts. New keys are tried with the provider
 * first, so a typing mistake never replaces a connection that works.
 */
class Connector
{
    /** Ids an incoming webhook is matched on. Each one belongs to a single agency. */
    private const ADDRESSES = [
        'whatsapp' => ['phone_number_id', 'business_account_id'], 'facebook' => ['page_id'], 'instagram' => ['account_id'], 'meta_ads' => ['ad_account_id', 'page_id'], 'google_ads' => ['customer_id'],
    ];

    /** The secret that signs what the other side sends us. */
    private const SIGNED_WITH = ['app_secret', 'webhook_secret'];

    /** What stays when the keys are changed: the agency's own choices, and how far the mailbox was read. */
    private const KEPT = ['auto_reply', 'new_people', 'mailbox'];

    /** What belongs to one ad account: how far we have read it, and that it may have our customer groups. */
    private const KEPT_FOR_ACCOUNT = ['synced_at', 'leads_from', 'sends_groups'];

    public function __construct(
        private readonly ChannelManager $channels,
        private readonly GatewayManager $gateways,
        private readonly AdPlatforms $ads,
        private readonly AdDesk $adDesk,
        private readonly UpdateWording $wording,
        private readonly TenantContext $context,
    ) {}

    /** What a settings card shows. Secrets never leave the server, only whether one is saved. */
    public function card(Integration $integration): array
    {
        $definition = $integration->definition();
        $saved = $integration->credentials ?? [];

        return [
            'id' => $integration->id, 'provider' => $integration->provider, 'name' => $definition['name'], 'status' => $integration->status,
            'checked_at' => $integration->checked_at, 'error' => $integration->last_error, 'live' => $definition['live'], 'in_plan' => $this->isInPlan($integration),
            'fields' => collect($definition['fields'])->map(function (array $field, string $key) use ($saved, $integration) {
                $secret = $field['secret'] ?? false;

                return [
                    'key' => $key, 'label' => $field['label'], 'hint' => $field['hint'] ?? '', 'optional' => $field['optional'] ?? false, 'secret' => $secret, 'file' => $field['file'] ?? false,
                    'saved' => filled($saved[$key] ?? null), 'value' => $secret ? '' : (string) ($saved[$key] ?? $integration->config[$key] ?? ''),
                ];
            })->values(),
            'webhook' => $this->webhook($integration),
            'mailbox' => $integration->provider === 'email' && $integration->isLinked() ? [
                'is_read' => filled($saved['imap_host'] ?? null), 'read_at' => $integration->config['mailbox']['read_at'] ?? null, 'new_people' => $integration->config['new_people'] ?? false,
            ] : null,
            'wording' => $integration->provider === 'whatsapp' && $integration->status === 'connected' ? ['state' => $this->wording->latest()?->approval ?? 'none', 'note' => $this->wording->latest()?->approval_note] : null,
        ];
    }

    /**
     * Try the keys with the provider, then save them and switch the connection
     * on. Returns a warning when something still needs care.
     */
    public function connect(Integration $integration, array $values, User $by): ?string
    {
        $this->mustBeInPlan($integration);
        $definition = $integration->definition();
        if (! $definition['live']) {
            throw new UserFacing("There is no live link to {$definition['name']} yet. You can switch it on and type the numbers by hand.");
        }

        $saved = $integration->credentials ?? [];
        $credentials = collect($definition['fields'])->map(function (array $field, string $key) use ($values, $saved) {
            $value = trim((string) ($values[$key] ?? ''));

            // An empty secret means "keep the one you have".
            return $value === '' && ($field['secret'] ?? false) ? (string) ($saved[$key] ?? '') : $value;
        })->all();
        $open = Arr::where($credentials, fn (string $value, string $key) => ! ($definition['fields'][$key]['secret'] ?? false));
        $this->mustBeFree($integration, $open);

        $before = $integration->getAttributes();
        $practised = $integration->isSandbox();
        $account = AdPlatforms::idOf($integration);
        $config = $integration->config;
        // With another app behind it, our address has to be typed in there again.
        $isSameApp = Arr::only($credentials, self::SIGNED_WITH) === Arr::only($saved, self::SIGNED_WITH);
        $integration->fill(['credentials' => $credentials, 'status' => 'connected']);
        $kept = [...self::KEPT, ...($isSameApp ? ['webhook_at'] : []), ...(AdPlatforms::idOf($integration) === $account ? self::KEPT_FOR_ACCOUNT : [])];
        $integration->config = $open + Arr::only($config, $kept);
        try {
            $this->test($integration);
            $this->channels->liveGateway($integration->provider)?->listen($integration);
            $this->ads->live($integration->provider)?->listen($integration);
        } catch (SendFailed|UserFacing|AdFailed $e) {
            $integration->setRawAttributes($before, true);
            throw new UserFacing($e->getMessage());
        }
        $integration->fill(['checked_at' => now(), 'last_error' => null, 'connected_by' => $by->id])->save();
        Activity::log('connection.on', "{$by->name} connected {$definition['name']}.", $integration);

        if ($this->ads->live($integration->provider)) {
            $practised && $this->adDesk->endPractice($integration->provider);
            // Who wrote before today has had an answer, or does not expect one any more.
            isset($integration->config['leads_from']) || $integration->remember('leads_from', now()->toIso8601String());
            SyncAds::dispatch(agency()->id);
        }
        if ($integration->provider === 'whatsapp') {
            try {
                $this->wording->submit($by);
            } catch (UserFacing $e) {
                return $e->getMessage();
            }
        }

        return null;
    }

    /** Everything works on screen and nothing leaves TravelSetu. */
    public function practise(Integration $integration, User $by): void
    {
        $this->mustBeInPlan($integration);
        if ($integration->isLinked()) {
            throw new UserFacing('Disconnect the live account before testing.');
        }
        // The enquiry form is a page of ours, so there is nothing to practise: it is simply open.
        $status = $integration->provider === 'website_form' ? 'connected' : 'sandbox';
        $integration->update(['status' => $status, 'credentials' => null, 'config' => Arr::only($integration->config, ['auto_reply']), 'checked_at' => now(), 'last_error' => null, 'connected_by' => $by->id]);
        Activity::log('connection.practice', "{$by->name} switched on {$integration->definition()['name']}.", $integration);
    }

    public function disconnect(Integration $integration, User $by): void
    {
        if ($integration->isSandbox() && $this->ads->live($integration->provider)) {
            $this->adDesk->endPractice($integration->provider);
        }
        $integration->update(['status' => 'disconnected', 'credentials' => null, 'config' => Arr::only($integration->config, ['auto_reply']), 'last_error' => null]);
        Activity::log('connection.off', "{$by->name} disconnected {$integration->definition()['name']}.", $integration);
    }

    /** Ask the provider again. Returns the problem in words, or null when all is well. */
    public function check(Integration $integration): ?string
    {
        if (! $integration->isLinked()) {
            return null;
        }
        try {
            $this->test($integration);
        } catch (SendFailed|UserFacing|AdFailed $e) {
            // A provider that is briefly down does not switch the connection off.
            $isBrief = ! $e instanceof UserFacing && $e->canRetry;
            $integration->update(['checked_at' => now(), 'last_error' => mb_substr($e->getMessage(), 0, 490)] + ($isBrief ? [] : ['status' => 'error']));

            return $e->getMessage();
        }
        $integration->update(['status' => 'connected', 'checked_at' => now(), 'last_error' => null]);

        return null;
    }

    /** Once a day, so an expired key is noticed before a traveller is. */
    public function checkAll(): void
    {
        Integration::query()->linked()->get()->each(fn (Integration $integration) => $this->check($integration));
    }

    /** The address the agency types into its own Meta app, Google Ads or Razorpay account. */
    private function webhook(Integration $integration): ?array
    {
        $isGoogle = $integration->provider === 'google_ads';
        if (! $integration->isLinked() || (! $isGoogle && Arr::only($integration->credentials ?? [], self::SIGNED_WITH) === [])) {
            return null;
        }
        $isRazorpay = $integration->provider === 'razorpay';

        return [
            'url' => route($isGoogle ? 'webhooks.google-leads' : ($isRazorpay ? 'webhooks.razorpay' : 'webhooks.meta'), $integration->webhook_key),
            'token' => $isRazorpay ? null : $integration->webhookToken(),
            'arrived_at' => $integration->config['webhook_at'] ?? null,
        ];
    }

    private function test(Integration $integration): void
    {
        $this->channels->liveGateway($integration->provider)?->check($integration);
        $this->gateways->live($integration->provider)?->check($integration);

        if ($found = $this->ads->live($integration->provider)?->check($integration)) {
            if ($found['currency'] !== agency()->currency) {
                throw new UserFacing("This ad account counts in {$found['currency']} and your agency in ".agency()->currency.'. TravelSetu can only compare what an ad costs with what it earns when both are the same.');
            }
            $integration->config = ['account_name' => $found['name'], 'currency' => $found['currency'], 'timezone' => $found['timezone']] + $integration->config;
        }
    }

    private function isInPlan(Integration $integration): bool
    {
        $definition = $integration->definition();
        $feature = $definition['feature'] ?? ($definition['category'] === 'channel' ? "channel.{$integration->provider}" : null);

        return $feature === null || agency()->allows($feature);
    }

    private function mustBeInPlan(Integration $integration): void
    {
        if (! $this->isInPlan($integration)) {
            throw new UserFacing("{$integration->definition()['name']} is not part of your plan. You can change your plan in Settings, Plan.");
        }
    }

    /** Two agencies on one number would read each other's messages. */
    private function mustBeFree(Integration $integration, array $open): void
    {
        foreach (self::ADDRESSES[$integration->provider] ?? [] as $key) {
            $taken = $this->context->system(fn () => Integration::query()->linked()->where('provider', $integration->provider)
                ->where('id', '<>', $integration->id)->where("config->{$key}", $open[$key])->exists());

            if ($taken) {
                throw new UserFacing("This {$integration->definition()['fields'][$key]['label']} is already connected to another TravelSetu account. Disconnect it there first.");
            }
        }
    }
}
