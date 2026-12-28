<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Jobs\SyncAds;
use App\Models\Integration;
use App\Services\Activity;
use App\Services\Ads\AdPlatforms;
use App\Services\Ads\Google\GoogleApi;
use App\Services\Connections\Connector;
use App\Services\Messaging\UpdateWording;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class IntegrationController extends Controller
{
    /** The only ports for mail, so this form can't be used to knock on other doors. */
    private const SMTP_PORTS = ['587', '465', '25', '26', '2525', '2465', '2587'];

    private const IMAP_PORTS = ['993', '143'];

    /** Ids that are numbers. People paste them the way they are shown, such as act_123 or 123-456-7890. */
    private const NUMBERS = ['phone_number_id', 'business_account_id', 'page_id', 'account_id', 'ad_account_id', 'instagram_id', 'dataset_id', 'customer_id', 'manager_id', 'conversion_action'];

    public function __construct(private readonly Connector $connector) {}

    /** Connect with real keys, or switch it on without an account ("practise"). */
    public function connect(Request $request, Integration $integration): RedirectResponse
    {
        $name = $integration->definition()['name'];

        $mode = $request->validate(['mode' => ['sometimes', Rule::in(['testing', 'production', 'skip'])]])['mode'] ?? null;
        if ($mode === 'skip') {
            return $this->disconnect($request, $integration);
        }
        if ($mode === 'testing' || ($mode === null && $request->boolean('practise'))) {
            $this->connector->practise($integration, $request->user());

            return $this->done("{$name} is on.");
        }

        foreach (array_filter($request->only(self::NUMBERS), is_string(...)) as $key => $value) {
            $request->merge([$key => preg_replace('/^act_|[\s-]+/', '', $value)]);
        }
        $saved = $integration->credentials ?? [];
        $rules = $labels = [];
        foreach ($integration->definition()['fields'] as $key => $field) {
            // A secret that is already saved may stay empty.
            $mayBeEmpty = ($field['optional'] ?? false) || (($field['secret'] ?? false) && filled($saved[$key] ?? null));
            $rules[$key] = [$mayBeEmpty ? 'nullable' : 'required', ...match (true) {
                // Google's account numbers always have ten digits.
                in_array($key, self::NUMBERS, true) => ['string', 'max:40', in_array($key, ['customer_id', 'manager_id'], true) ? 'regex:/^\d{10}$/' : 'regex:/^\d+$/'],
                $key === 'service_account' => ['string', 'max:10000', fn (string $a, string $value, Closure $fail) => GoogleApi::isKeyFile($value) || $fail('This is not the key file of a service account. It is a .json file that Google Cloud gives you once.')],
                default => $this->rulesFor($key),
            }];
            $labels[$key] = $field['label'];
        }
        $data = $request->validate($rules, [
            '*.required' => 'Fill in the :attribute.', '*.regex' => 'This :attribute does not look right.', 'site.url' => 'Paste the full address, with https://.',
            'smtp_port.in' => 'Mail is sent on port 587 or 465.', 'imap_port.in' => 'Mail is read on port 993 or 143.',
        ], $labels);
        $warning = $this->connector->connect($integration, $data, $request->user());

        return $this->done("{$name} is connected.")->with('error', $warning);
    }

    /** Should someone who writes to the agency's mailbox for the first time become a lead? */
    public function newPeople(Request $request, Integration $integration): RedirectResponse
    {
        abort_unless($integration->provider === 'email', 404);
        $isOn = $request->validate(['on' => ['required', 'boolean']])['on'];
        $integration->update(['config' => ['new_people' => (bool) $isOn] + $integration->config]);

        return $this->done($isOn ? 'Everyone who writes to this address becomes a lead.' : 'Only people you already know show up in the inbox.');
    }

    /** Keep the agency's customer groups in this ad account up to date. */
    public function groups(Request $request, Integration $integration): RedirectResponse
    {
        abort_unless(in_array($integration->provider, AdPlatforms::CHANNELS, true) && $integration->isUsable(), 404);
        $isOn = $request->boolean('on');
        $integration->remember('sends_groups', $isOn);
        Activity::log('connection.groups', "{$request->user()->name} ".($isOn ? 'started' : 'stopped')." sending customer groups to {$integration->definition()['name']}.", $integration);
        $isOn && SyncAds::dispatch(agency()->id, true);

        return $this->done($isOn ? 'Your groups are on their way. This can take some minutes.' : 'Your groups are not sent any more. The lists stay in your ad account until you delete them there.');
    }

    /** Send the standard WhatsApp message for approval again. */
    public function wording(Request $request, UpdateWording $wording): RedirectResponse
    {
        $wording->submit($request->user());

        return $this->done('Sent to WhatsApp. The answer usually comes within a day.');
    }

    public function check(Integration $integration): RedirectResponse
    {
        if ($integration->isSandbox()) {
            return $this->done('Working, without a real account.');
        }
        $problem = $this->connector->check($integration);

        return $problem === null ? $this->done('Checked just now. It works.') : back(303)->with('error', $problem);
    }

    public function disconnect(Request $request, Integration $integration): RedirectResponse
    {
        $this->connector->disconnect($integration, $request->user());

        return $this->done("{$integration->definition()['name']} is switched off. Its keys were deleted.");
    }

    private function rulesFor(string $key): array
    {
        return match ($key) {
            'smtp_port' => $this->portIn(self::SMTP_PORTS), 'imap_port' => $this->portIn(self::IMAP_PORTS),
            'from_address' => ['string', 'max:255', 'email'], 'site' => ['string', 'max:255', 'url:http,https'], 'smtp_host', 'imap_host' => ['string', 'max:255', 'regex:/^[a-z0-9.-]+$/i'],
            default => ['string', 'max:2000'],
        };
    }

    /** A developer's own mail server may use any port. */
    private function portIn(array $ports): array
    {
        return config('travelsetu.allow_private_hosts') ? ['integer', 'between:1,65535'] : [Rule::in($ports)];
    }
}
