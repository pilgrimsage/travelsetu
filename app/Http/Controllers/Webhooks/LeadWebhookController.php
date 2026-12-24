<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\TakeAdLead;
use App\Models\Integration;
use App\Services\Ads\Google\GoogleAds;
use App\Services\Leads\OutsideLead;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Leads that other companies' servers send us. */
class LeadWebhookController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * Google Ads calls this the moment somebody sends the form of an ad. It
     * tries again after a 5XX answer, and gives up after a 4XX.
     *
     * Docs: https://developers.google.com/google-ads/webhook/docs/implementation
     */
    public function google(Request $request, string $key): JsonResponse
    {
        $account = $this->owner('google_ads', $key);
        abort_unless(hash_equals($account->webhookToken(), (string) $request->input('google_key')), 401);
        $found = GoogleAds::leadFrom($request->all());

        $this->context->run($account->agency_id, function () use ($account, $found) {
            $account->webhookArrived();
            // Google's own "Send test data" button: the address works, but nobody is asking for a trip.
            $found['id'] !== '' && ! $found['is_test'] && TakeAdLead::dispatch($account->id, $found);
        });

        return response()->json(new \stdClass);
    }

    /** Any other service, or the agency's own website. The long key in the address is the password. */
    public function any(Request $request, string $key, OutsideLead $leads): JsonResponse
    {
        $form = $this->owner('website_form', $key);
        $lead = $this->context->run($form->agency_id, function () use ($request, $leads) {
            abort_unless(agency()->canWork(), 403, 'This TravelSetu account is not open.');

            return $leads->receive($request->all());
        });

        return response()->json(['ok' => true, 'lead' => $lead->ref]);
    }

    private function owner(string $provider, string $key): Integration
    {
        return $this->context->system(fn () => Integration::query()->where('provider', $provider)->where('webhook_key', $key)->where('status', '<>', 'disconnected')->firstOrFail());
    }
}
