<?php

namespace App\Http\Controllers\App;

use App\Enums\Channel;
use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Http\Requests\ItineraryRequest;
use App\Models\Conversation;
use App\Models\Itinerary;
use App\Models\ItineraryTemplate;
use App\Models\ItineraryVersion;
use App\Models\Lead;
use App\Models\PriceItem;
use App\Models\User;
use App\Services\Itineraries\Design;
use App\Services\Itineraries\ItineraryBuilder;
use App\Services\Itineraries\ItineraryDocument;
use App\Services\Itineraries\ItineraryExporter;
use App\Services\Itineraries\ItineraryPricing;
use App\Services\Leads\LeadIntake;
use App\Services\Messaging\ChannelManager;
use App\Services\Payments\Tcs;
use App\Support\Images;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

class ItineraryController extends Controller
{
    public const TABS = ['masters', 'copies', 'sent'];

    public function __construct(private readonly ItineraryBuilder $builder) {}

    public function index(Request $request): Response
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'masters';
        $search = trim((string) $request->query('q'));

        return Inertia::render('itineraries/Index', [
            'tab' => $tab,
            'filters' => ['q' => $search, 'category' => $request->query('category'), 'status' => $request->query('status')],
            'amounts' => fn () => [
                'masters' => ItineraryTemplate::query()->masters()->where('is_admin_only', false)->count(),
                'copies' => ItineraryTemplate::query()->where('kind', 'copy')->count(),
                'sent' => Itinerary::query()->count(),
            ],
            'plans' => fn () => $tab === 'masters' ? $this->plans($search) : [],
            'copies' => fn () => $tab === 'copies' ? $this->copies($search, $request->query('category')) : [],
            'versions' => fn () => $tab === 'sent' ? $this->versions($search, $request->query('status')) : null,
            'categories' => fn () => agency()->setting('itinerary.categories'),
            'hotelCategories' => ['3 Star', '3 Star Premium', '4 Star', '5 Star'],
            'limit' => fn () => $this->builder->room(),
        ]);
    }

    public function show(ItineraryVersion $version, ItineraryPricing $pricing, ChannelManager $channels): Response
    {
        $version->load(['itinerary.lead', 'itinerary.template', 'priceItem']);
        $itinerary = $version->itinerary;
        $lead = $itinerary->lead;
        $user = request()->user();

        return Inertia::render('itineraries/Show', [
            'version' => Present::version($version) + [
                'content' => $version->content, 'options' => $version->options, 'adults' => $version->adults, 'children' => $version->children,
                'price_item_id' => $version->price_item_id, 'base_price' => $version->base_price, 'supplier_cost' => $version->supplier_cost,
                'discount_type' => $version->discount_type, 'discount_value' => $version->discount_value, 'discount_reason' => $version->discount_reason,
                'show_original_price' => $version->show_original_price, 'is_editable' => $version->isEditable(),
            ],
            'versions' => fn () => $itinerary->versions()->orderByDesc('number')->get()->map(fn (ItineraryVersion $v) => Present::version($v->setRelation('itinerary', $itinerary))),
            'lead' => fn () => $lead === null ? null : Present::leadBrief($lead) + [
                'requests' => $lead->requests, 'hotel_category' => $lead->hotel_category, 'budget' => $lead->budget_per_person, 'pickup' => $lead->pickup, 'drop_off' => $lead->drop_off,
                'adults' => $lead->adults, 'children' => $lead->children, 'summary' => Conversation::query()->where('lead_id', $lead->id)->whereNotNull('summary')->latest('summarised_at')->value('summary'),
                'conversation_id' => Conversation::query()->where('lead_id', $lead->id)->latest('last_message_at')->value('id'),
            ],
            'channels' => fn () => $lead === null ? [] : $this->channelsFor($lead, $channels),
            'blockers' => fn () => $this->builder->blockers($version),
            'message' => fn () => $lead === null ? '' : $this->builder->defaultText($version),
            'prices' => fn () => $pricing->options($itinerary->destination, $itinerary->nights, $version->content['trip']['hotel'] ?? null, $lead?->travel_date)->take(12)->map(fn (PriceItem $p) => $this->price($p))->values(),
            'template' => fn () => $itinerary->template?->only('id', 'name'),
            'mayEditMaster' => fn () => $this->mayEditMaster($user),
            'photos' => Inertia::optional(fn () => $this->library()),
            'plans' => Inertia::optional(fn () => $this->startingPoints()),
            'desk' => fn () => self::desk($itinerary->destination),
        ]);
    }

    public function start(Request $request, LeadIntake $intake): RedirectResponse
    {
        $data = $request->validate([
            'template_id' => ['required', 'integer', 'exists:itinerary_templates,id'],
            'lead_id' => ['nullable', 'required_without:contact', 'integer', 'exists:leads,id'],
            'contact' => ['nullable', 'array'],
            'contact.name' => ['required_with:contact', 'string', 'max:120'],
            'contact.phone' => ['nullable', 'required_without_all:contact.email,lead_id', 'string', 'max:32', 'regex:/^[0-9+()\-.\s]{6,}$/'],
            'contact.email' => ['nullable', 'email', 'max:255'],
            'contact.travel_date' => ['nullable', 'date'],
            'contact.adults' => ['nullable', 'integer', 'between:1,500'],
            'contact.children' => ['nullable', 'integer', 'between:0,200'],
        ], [
            'lead_id.required_without' => 'Choose who this itinerary is for.', 'contact.name.required_with' => 'Type a name.',
            'contact.phone.required_without_all' => 'Add a phone number or an email.', 'contact.phone.regex' => 'This does not look like a phone number.',
        ]);

        $template = ItineraryTemplate::query()->findOrFail($data['template_id']);
        if ($template->is_admin_only) {
            throw new UserFacing('This plan is only a base for other masters. Choose one of the ready plans.');
        }
        $lead = isset($data['lead_id'])
            ? Lead::query()->findOrFail($data['lead_id'])
            : $intake->capture(array_filter($data['contact'], fn ($value) => $value !== null) + [
                'channel' => isset($data['contact']['phone']) ? Channel::WhatsApp->value : Channel::Email->value, 'source' => 'Added with an itinerary',
                'destination' => $template->destination, 'nights' => $template->nights, 'assigned_to' => $request->user()->id,
            ]);

        return redirect()->route('itineraries.show', $this->builder->start($template, $lead, $request->user()))->with('success', "A copy for {$lead->name} is ready. The master did not change.");
    }

    public function update(ItineraryRequest $request, ItineraryVersion $version): RedirectResponse
    {
        $version->load('itinerary');
        $saved = $this->builder->save($version, $request->version(), $request->user());

        return redirect()->route('itineraries.show', $saved, 303)
            ->with('success', $saved->is($version) ? 'Saved.' : "Saved as version {$saved->number}. The traveller still sees version {$version->number} until you send this one.");
    }

    public function send(Request $request, ItineraryVersion $version): RedirectResponse
    {
        $data = $request->validate(['channel' => ['required', Rule::enum(Channel::class)], 'text' => ['nullable', 'string', 'max:3000']]);
        $version->load('itinerary.lead');
        $channel = Channel::from($data['channel']);
        $this->builder->send($version, $channel, $data['text'] ?? null, $request->user());

        return $this->done("Sent to {$version->itinerary->lead->name} on {$channel->label()}.");
    }

    /** Keep this version as a saved copy, or write it into the shared master. */
    public function copy(Request $request, ItineraryVersion $version): RedirectResponse
    {
        $data = $request->validate([
            'master' => ['boolean'],
            'nickname' => ['required_unless:master,true', 'nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:40'],
            'is_favourite' => ['boolean'],
            'for_lead' => ['boolean'],
        ], ['nickname.required_unless' => 'Give the copy a name, so you can find it again.']);
        $version->load('itinerary.template');
        $this->rememberCategory($data['category'] ?? null);

        $template = $this->builder->saveAsTemplate($version, $data + ['lead_id' => ($data['for_lead'] ?? false) ? $version->itinerary->lead_id : null], $request->user());

        return $this->done(($data['master'] ?? false) ? "The master {$template->name} now has these changes." : "Saved as “{$template->nickname}”. Find it under Saved copies.");
    }

    public function photo(Request $request): JsonResponse
    {
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240']], ['photo.max' => 'Use a photo smaller than 10 MB.']);
        $path = Images::store($request->file('photo'), 'photos');

        return response()->json(['path' => $path, 'url' => Images::url($path)]);
    }

    public function download(ItineraryVersion $version, string $format, ItineraryDocument $document, ItineraryExporter $exporter): FileResponse
    {
        $version->load('itinerary');

        return $exporter->download($document->fromVersion($version), $format, inline: false);
    }

    public function destroy(Itinerary $itinerary): RedirectResponse
    {
        if ($itinerary->versions()->whereNotNull('sent_at')->exists()) {
            throw new UserFacing('This itinerary was already sent, so it stays on record. You can send a newer version.');
        }
        $itinerary->delete();

        return redirect()->route('itineraries.index', ['tab' => 'sent'], 303)->with('success', 'Itinerary removed.');
    }

    /** What the editor needs to draw a plan in the browser. */
    public static function desk(?string $destination): array
    {
        $agency = agency();

        return [
            'designs' => Design::ALL, 'sections' => Design::SECTIONS, 'fields' => Design::FIELDS, 'defaults' => Design::defaultOptions(), 'currencies' => ItineraryRequest::CURRENCIES,
            'tcs' => app(Tcs::class)->warning($destination),
            'photoBase' => Storage::disk('public')->url(''), 'footer' => (string) $agency->setting('itinerary.footer'), 'categories' => $agency->setting('itinerary.categories'),
            'agency' => [
                'name' => $agency->name, 'tagline' => $agency->tagline, 'address' => implode(', ', $agency->addressLines()), 'phone' => $agency->support_phone,
                'email' => $agency->support_email, 'website' => $agency->website, 'gstin' => $agency->gstin, 'logo' => Images::url($agency->logo_path),
            ],
        ];
    }

    /** Photos uploaded before, newest first. */
    public static function library(): array
    {
        $disk = Storage::disk('public');

        return collect($disk->files('agencies/'.agency()->id.'/photos'))
            ->sortByDesc(fn (string $path) => $disk->lastModified($path))->take(60)
            ->map(fn (string $path) => ['path' => $path, 'url' => $disk->url($path)])->values()->all();
    }

    public static function rememberCategory(?string $category): void
    {
        $known = agency()->setting('itinerary.categories');
        if ($category && ! in_array($category, $known, true)) {
            agency()->putSettings(['itinerary' => ['categories' => [...$known, $category]]]);
        }
    }

    public static function mayEditMaster(User $user): bool
    {
        return $user->accessLevel('itineraries')->value >= (agency()->setting('itinerary.who_can_save_master') === 'anyone' ? 2 : 3);
    }

    /** Ready plans to start from, for the "Change plan" list. */
    public static function startingPoints(): array
    {
        return ItineraryTemplate::query()->where('is_admin_only', false)->orderBy('kind', 'desc')->orderBy('name')->get(['id', 'name', 'nickname', 'kind', 'destination', 'nights', 'hotel_category'])->toArray();
    }

    /** Masters, with the different lengths of one plan on one card. */
    private function plans(string $search): array
    {
        return ItineraryTemplate::query()->masters()
            ->when($search !== '', fn ($q) => $this->find($q, $search, ['name', 'destination']))
            ->orderBy('is_admin_only')->orderBy('name')->get()
            ->groupBy(fn (ItineraryTemplate $t) => self::family($t->name))
            ->map(function ($group, string $name) {
                $first = $group->sortBy('nights')->first();

                return [
                    'name' => $name, 'destination' => $first->destination, 'hotel_category' => $first->hotel_category, 'design' => $first->design, 'is_admin_only' => $first->is_admin_only,
                    'cover' => Images::url($first->content['cover'] ?? null), 'route' => $first->content['route'] ?? null, 'days' => collect($first->content['days'] ?? [])->pluck('title')->filter()->take(3)->values(),
                    'lengths' => $group->sortBy('nights')->map(fn (ItineraryTemplate $t) => ['id' => $t->id, 'nights' => $t->nights, 'label' => $t->durationLabel()])->values(),
                    'updated_at' => $group->max('updated_at'),
                ];
            })->values()->all();
    }

    private function copies(string $search, mixed $category): array
    {
        return ItineraryTemplate::query()->where('kind', 'copy')->with(['lead:id,name', 'customer:id,name', 'author:id,name,photo_path', 'source:id,name'])
            ->when($search !== '', fn ($q) => $this->find($q, $search, ['name', 'nickname', 'destination']))
            ->when(is_string($category) && $category !== '', fn ($q) => $category === 'favourites' ? $q->where('is_favourite', true) : $q->where('category', $category))
            ->orderByDesc('is_favourite')->latest('updated_at')->get()
            ->map(fn (ItineraryTemplate $t) => [
                'id' => $t->id, 'name' => $t->nickname ?: $t->name, 'title' => $t->content['title'] ?? $t->name, 'category' => $t->category, 'destination' => $t->destination, 'nights' => $t->nights, 'hotel_category' => $t->hotel_category,
                'design' => $t->design, 'is_favourite' => $t->is_favourite, 'for' => $t->lead?->name ?? $t->customer?->name, 'source' => $t->source?->name, 'by' => $t->author?->name, 'updated_at' => $t->updated_at,
            ])->all();
    }

    private function versions(string $search, mixed $status): mixed
    {
        // One row for each itinerary: its newest version.
        return ItineraryVersion::query()->with('itinerary.lead:id,name,agency_id')
            ->whereHas('itinerary')->whereIn('id', ItineraryVersion::query()->selectRaw('max(id)')->groupBy('itinerary_id'))
            ->when(in_array($status, ['draft', 'sent', 'approved'], true), fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->whereHas('itinerary', fn ($q) => $q->where(fn ($q) => $this->find($q, $search, ['title', 'ref', 'destination'])->orWhereHas('lead', fn ($q) => $this->find($q, $search, ['name'])))))
            ->latest('updated_at')->paginate(15)->withQueryString()
            ->through(fn (ItineraryVersion $v) => Present::version($v) + ['lead' => $v->itinerary->lead?->only('id', 'name')]);
    }

    private function channelsFor(Lead $lead, ChannelManager $channels): array
    {
        return collect(Channel::inbox())->map(fn (Channel $channel) => [
            'key' => $channel->value, 'label' => $channel->label(),
            'why' => match (true) {
                ! $channels->canSend($channel) => 'Not connected',
                $channel === Channel::Email && ! $lead->email => 'No email address',
                $channel === Channel::WhatsApp && ! $lead->phone_norm => 'No phone number',
                in_array($channel, [Channel::Facebook, Channel::Instagram], true) && ! Conversation::query()->where('lead_id', $lead->id)->where('channel', $channel)->exists() => 'They have not written here',
                default => null,
            },
        ])->values()->all();
    }

    private function price(PriceItem $p): array
    {
        return $p->only('id', 'name', 'nights', 'hotel_category', 'season', 'price', 'supplier_cost', 'currency', 'unit') + ['valid_to' => $p->valid_to?->toDateString()];
    }

    private function find(Builder $query, string $text, array $columns): Builder
    {
        $like = '%'.addcslashes(mb_substr($text, 0, 80), '%_\\').'%';

        return $query->where(fn ($q) => collect($columns)->each(fn (string $column) => $q->orWhere($column, 'ilike', $like)));
    }

    /** "Bhutan classic 3N/4D" and "Bhutan classic 5N/6D" are one plan in two lengths. */
    public static function family(string $name): string
    {
        return trim((string) Str::of($name)->replaceMatches('/[\s,(]*\d+\s*N\s*\/\s*\d+\s*D\)?$/iu', '')) ?: $name;
    }
}
