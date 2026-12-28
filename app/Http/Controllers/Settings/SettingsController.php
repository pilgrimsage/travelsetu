<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AccessLevel;
use App\Enums\Page;
use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Http\Requests\SettingsRequest;
use App\Models\AiService;
use App\Models\AiUsage;
use App\Models\Automation;
use App\Models\Integration;
use App\Models\Invitation;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\PlatformCampaign;
use App\Models\PriceItem;
use App\Models\Role;
use App\Models\User;
use App\Services\Activity;
use App\Services\Ads\AdAudiences;
use App\Services\Ads\AdPlatforms;
use App\Services\Ai\AiRunner;
use App\Services\Automation\OwnRules;
use App\Services\Billing\BillingDesk;
use App\Services\Billing\PlanCatalogue;
use App\Services\Calendar\AppointmentDesk;
use App\Services\Calendar\Holidays;
use App\Services\Connections\Connector;
use App\Services\Itineraries\Design;
use App\Services\Payments\Terms;
use App\Services\Team\MemberRecord;
use App\Services\Team\TeamDesk;
use App\Support\DateRange;
use App\Support\Qr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    /** Each tab has a method of the same name that loads it. */
    private const TABS = ['connections', 'marketing', 'ads', 'booking', 'pricing', 'itinerary', 'automations', 'ai', 'team', 'plan', 'other'];

    public function __construct(private readonly Connector $connector) {}

    public function show(?string $tab = null): Response|RedirectResponse
    {
        $tab ??= 'connections';
        abort_unless(in_array($tab, self::TABS, true), 404);

        return Inertia::render('settings/Show', ['tab' => $tab, 'desk' => fn () => app()->call([$this, $tab])]);
    }

    public function update(SettingsRequest $request): RedirectResponse
    {
        $section = $request->validated('section');
        $values = $request->values();

        if ($section === 'currency') {
            $this->changeCurrency($values);
        } else {
            agency()->putSettings([$section => $values ?? '']);
        }
        Activity::log('settings.changed', "{$request->user()->name} changed the settings for ".str_replace('_', ' ', $section).'.', properties: ['section' => $section]);

        return $this->done('Saved.');
    }

    public function terms(Request $request, Terms $terms): RedirectResponse
    {
        $data = $request->validate(['lines' => ['required', 'array', 'min:1', 'max:30'], 'lines.*' => ['nullable', 'string', 'max:500']], ['lines.required' => 'Write at least one line.']);
        if (array_filter(array_map(fn ($line) => trim((string) $line), $data['lines'])) === []) {
            throw new UserFacing('Write at least one line.');
        }
        $version = $terms->publish(array_map(strval(...), $data['lines']));

        return $this->done("Version {$version->version} is live. Payments from now on use it.");
    }

    public function connections(AiRunner $ai): array
    {
        $service = $ai->service('chat');

        return [
            'cards' => $this->cards(['whatsapp', 'facebook', 'instagram', 'email', 'razorpay']),
            'ai' => $service ? $this->service($service) : null,
            'signature' => agency()->setting('email.signature'),
        ];
    }

    public function marketing(AdPlatforms $ads, AdAudiences $audiences): array
    {
        $cards = $this->cards(array_values(array_unique(AdPlatforms::CONNECTIONS)))->keyBy('provider');
        $connected = $ads->connected();

        return [
            'accounts' => collect(AdPlatforms::MANAGERS)->keys()->map(fn (string $provider) => $cards[$provider] + ['account' => ($account = $connected->get($provider)) ? $this->adAccount($account, $audiences) : null]),
            'platforms' => collect(AdPlatforms::NAMES)->diffKeys(AdPlatforms::CHANNELS)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label] + $cards[AdPlatforms::CONNECTIONS[$key]])->values(),
        ];
    }

    public function ads(): array
    {
        $link = route('public.enquiry', agency()->form_key);
        $form = Integration::for('website_form');

        return [
            'form' => $this->connector->card($form), 'link' => $link, 'qr' => Qr::svg($link), 'leads' => agency()->setting('leads'), 'team' => $this->sellers(),
            'address' => route('webhooks.leads', $form->webhook_key),
        ];
    }

    public function booking(): array
    {
        $today = agency()->today();

        return [
            'rules' => agency()->setting('booking'), 'kinds' => AppointmentDesk::KINDS, 'link' => route('public.booking', agency()->form_key),
            'holidays' => Holidays::between($today, $today->addYear(), 'IN'),
        ];
    }

    public function pricing(): array
    {
        return [
            'items' => PriceItem::query()->with('approver')->orderByRaw("case status when 'draft' then 0 when 'approved' then 1 when 'archived' then 2 else 99 end")->orderBy('category')->orderBy('name')->limit(1000)->get()
                ->map(fn (PriceItem $item) => [
                    'id' => $item->id, 'name' => $item->name, 'category' => $item->category, 'destination' => $item->destination, 'nights' => $item->nights, 'hotel_category' => $item->hotel_category, 'season' => $item->season,
                    'valid_from' => $item->valid_from?->toDateString(), 'valid_to' => $item->valid_to?->toDateString(), 'unit' => $item->unit, 'price' => $item->price, 'supplier_cost' => $item->supplier_cost, 'notes' => $item->notes,
                    'status' => $item->status, 'approved_by' => $item->approver?->name, 'approved_at' => $item->approved_at,
                ]),
        ];
    }

    public function itinerary(): array
    {
        $lead = Lead::query()->whereNotNull(['travel_date', 'destination', 'budget_per_person', 'hotel_category'])->latest('id')->first();
        $people = $lead?->people() ?? 2;

        return [
            'values' => ['sections' => Design::defaultOptions()['sections'], 'fields' => array_map(boolval(...), agency()->setting('itinerary.fields', []) + array_fill_keys(array_keys(Design::FIELDS), true))] + agency()->setting('itinerary'),
            'designs' => Design::ALL, 'sections' => Design::SECTIONS, 'fields' => Design::FIELDS,
            // What a traveller would see, taken from a real lead when there is one.
            'sample' => [
                'name' => $lead?->name ?? 'Asha Sen', 'dates' => ($lead?->travel_date ?? agency()->today()->addDays(60))->format('j M Y'), 'people' => "{$people} travellers", 'hotel' => $lead?->hotel_category ?? '3 Star Premium',
                'pickup' => $lead?->pickup ?? 'Bagdogra Airport', 'drop' => $lead?->drop_off ?? 'Bagdogra Airport', 'vehicle' => Design::vehicleFor($people), 'price' => agency()->money($lead?->budget_per_person ?? 48000).' per person',
            ],
        ];
    }

    public function automations(OwnRules $own): array
    {
        return [
            'rules' => Automation::query()->where('is_own', false)->orderBy('sort')->get()->map(Present::automation(...)),
            'own' => $own->page(request()->user()),
        ];
    }

    public function ai(AiRunner $ai): array
    {
        return [
            'services' => AiService::query()->orderBy('id')->get()->map($this->service(...)), 'vendors' => AiRunner::VENDORS, 'values' => agency()->setting('ai'),
            'month' => (float) DateRange::of('month')->onTime(AiUsage::query(), 'created_at')->sum('cost'), 'replies' => ['used' => $ai->repliesThisMonth(), 'limit' => agency()->limit('ai_replies')],
        ];
    }

    public function team(TeamDesk $desk, MemberRecord $record, Request $request): array
    {
        $open = Lead::query()->open()->toBase()->groupBy('assigned_to')->select('assigned_to', DB::raw('count(*) as total'))->pluck('total', 'assigned_to');

        return [
            'members' => User::query()->with('role')->orderByDesc('is_active')->orderBy('id')->get()->map(fn (User $user) => $record->row($user) + ['open_leads' => (int) ($open[$user->id] ?? 0), 'is_me' => $user->is($request->user())]),
            'invitations' => Invitation::query()->with(['role', 'inviter'])->whereNull('accepted_at')->latest('id')->get()
                ->map(fn (Invitation $i) => ['id' => $i->id, 'name' => $i->name, 'email' => $i->email, 'role' => $i->role->name, 'by' => $i->inviter?->name, 'expires_at' => $i->expires_at, 'is_open' => $i->isOpen()]),
            'roles' => $this->roles(), 'pages' => Page::options(), 'levels' => array_map(fn (AccessLevel $level) => ['value' => $level->value, 'label' => $level->label()], AccessLevel::cases()),
            'seats' => ['left' => $desk->seatsLeft(), 'limit' => agency()->limit('team_members')],
        ];
    }

    public function plan(PlanCatalogue $plans, BillingDesk $billing): array
    {
        return $plans->desk($billing);
    }

    public function other(Terms $terms): array
    {
        $current = $terms->current()->loadMissing('publisher');

        return [
            'terms' => ['version' => $current->version, 'lines' => $current->lines, 'published_at' => $current->created_at, 'published_by' => $current->publisher?->name],
            'currency' => ['value' => agency()->currency, 'options' => SettingsRequest::currencies(), 'locked' => Invoice::query()->exists()],
            'payments' => agency()->setting('payments'), 'tax' => agency()->setting('tax'), 'gst_in_plan' => agency()->allows('payments.gst'), 'tcs' => agency()->country === 'IN' ? agency()->setting('tcs') : null, 'calls' => agency()->setting('calls'), 'aftersales' => agency()->setting('aftersales'),
            'leads' => agency()->setting('leads'), 'review_link' => agency()->setting('review_link'), 'pages' => Page::options(),
        ];
    }

    /** What we know about a connected ad account, besides its keys. */
    private function adAccount(Integration $account, AdAudiences $audiences): array
    {
        return [
            'name' => $account->config['account_name'] ?? null, 'looked_at' => $account->config['synced_at'] ?? null, 'manager' => AdPlatforms::MANAGERS[$account->provider],
            'campaigns' => PlatformCampaign::query()->where('provider', $account->provider)->where('account_id', AdPlatforms::idOf($account))->whereIn('status', PlatformCampaign::ALIVE)->count(),
            'sends_groups' => $audiences->isOn($account), 'groups' => $audiences->isOn($account) ? $audiences->overview($account) : [],
        ];
    }

    private function changeCurrency(string $currency): void
    {
        if ($currency !== agency()->currency && Invoice::query()->exists()) {
            throw new UserFacing('You already have invoices in '.agency()->currency.', so the home currency can\'t change any more.');
        }
        agency()->update(['currency' => $currency]);
    }

    private function cards(array $providers)
    {
        $rows = Integration::query()->whereIn('provider', $providers)->get()->keyBy('provider');

        return collect($providers)->filter(fn (string $p) => $rows->has($p))->map(fn (string $p) => $this->connector->card($rows[$p]))->values();
    }

    private function service(AiService $service): array
    {
        return [
            'id' => $service->id, 'key' => $service->key, 'label' => $service->label, 'use' => $service->use, 'vendor' => $service->vendor, 'vendor_name' => AiRunner::VENDORS[$service->vendor] ?? ucfirst($service->vendor),
            'model' => $service->model, 'rate' => $service->rate, 'unit' => $service->unit, 'enabled' => $service->enabled, 'has_key' => filled($service->getRawOriginal('api_key')), 'checked_at' => $service->checked_at, 'error' => $service->last_error,
            // Voice and WhatsApp are paid services too, but not language models with a key of their own.
            'takes_key' => in_array($service->key, ['chat', 'summary'], true),
        ];
    }

    private function sellers()
    {
        return User::query()->with('role')->where('is_active', true)->orderBy('name')->get()->filter(fn (User $user) => $user->canOpen(Page::Leads, 2))->map(fn (User $user) => $user->brief() + ['takes_leads' => $user->takes_leads])->values();
    }

    private function roles()
    {
        return Role::query()->withCount(['users' => fn ($q) => $q->where('is_active', true)])->orderBy('sort')->orderBy('id')->get()
            ->map(fn (Role $role) => ['id' => $role->id, 'key' => $role->key, 'name' => $role->name, 'rights' => $role->allRights(), 'is_system' => $role->is_system, 'is_owner' => $role->isOwner(), 'people' => $role->users_count]);
    }
}
