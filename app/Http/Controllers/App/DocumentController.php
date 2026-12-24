<?php

namespace App\Http\Controllers\App;

use App\Enums\Channel;
use App\Enums\DocumentType;
use App\Enums\TripStatus;
use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Models\Message;
use App\Models\Traveller;
use App\Models\TravellerDocument;
use App\Models\Trip;
use App\Models\TripFile;
use App\Services\Activity;
use App\Services\Trips\Destinations;
use App\Services\Trips\TravellerPapers;
use App\Services\Trips\TravelPack;
use App\Services\Trips\TripReadiness;
use App\Support\Download;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** The travel pack of each trip: identity papers, checks and sending. */
class DocumentController extends Controller
{
    private const PER_PAGE = 12;

    public function index(Request $request, TripReadiness $readiness): Response
    {
        $show = in_array($request->query('show'), ['building', 'ready', 'blocked', 'delivered'], true) ? $request->query('show') : null;
        $group = is_string($request->query('group')) ? $request->query('group') : null;
        $search = mb_strtolower(trim((string) $request->query('q')));

        // Readiness is worked out from many tables, so open trips are loaded once and filtered here.
        $rows = Trip::query()->with([...TripReadiness::WITH, 'customer'])
            ->where(fn ($q) => $q->whereIn('status', [TripStatus::AwaitingAdvance->value, ...TripStatus::activeValues()])->orWhere(fn ($q) => $q->where('status', TripStatus::Completed)->where('ends_on', '>=', agency()->today()->subDays(30))))
            ->orderBy('starts_on')->limit(500)->get()->map(fn (Trip $trip) => $this->row($trip, $readiness->for($trip)));
        $listed = $rows->when($show, fn (Collection $r) => $r->where('state', $show))->when($group, fn (Collection $r) => $r->where('group_type', $group))
            ->when($search !== '', fn (Collection $r) => $r->filter(fn (array $row) => str_contains(mb_strtolower("{$row['customer']['name']} {$row['title']} {$row['ref']}"), $search)))->values();
        $page = max(1, $request->integer('page', 1));

        return Inertia::render('documents/Index', [
            'show' => $show, 'group' => $group, 'q' => $request->query('q'),
            'amounts' => ['building' => 0, 'ready' => 0, 'blocked' => 0, 'delivered' => 0, ...$rows->countBy('state')->all()],
            'groups' => $rows->whereNotNull('group_type')->countBy('group_type')->sortDesc()->all(),
            'trips' => (new LengthAwarePaginator($listed->forPage($page, self::PER_PAGE)->values(), $listed->count(), self::PER_PAGE, $page, ['path' => $request->url()]))->withQueryString(),
            'missing' => $rows->where('owed', '>', 0)->whereNotIn('status', ['completed'])->values()->map(fn (array $row) => ['id' => $row['id'], 'name' => $row['customer']['name'], 'title' => $row['title'], 'owed' => $row['owed'], 'starts_on' => $row['starts_on']])->all(),
            'internal' => TripFile::query()->with(['trip.customer', 'item'])->where('for_traveller', false)->latest('id')->limit(8)->get()
                ->map(fn (TripFile $file) => Present::file($file) + ['trip' => $file->trip->title, 'customer' => $file->trip->customer->name, 'vendor' => $file->item?->vendor])->all(),
        ]);
    }

    public function show(Trip $trip, TripReadiness $readiness, TravelPack $pack): Response
    {
        $trip->load([...TripReadiness::WITH, 'customer', 'travellers.documents.verifier']);
        $facts = $readiness->for($trip);

        return Inertia::render('documents/Show', [
            'trip' => fn () => Present::trip($trip) + [
                'type' => $trip->destination_type, 'emergency_contacts' => $trip->emergency_contacts, 'signed_at' => $trip->itinerary_signed_at, 'signed_by' => $trip->itinerary_signed_name,
                'approved_at' => $trip->pack_approved_at, 'sent_at' => $trip->pack_sent_at, 'portal' => route('public.trip', $trip->portal_token), 'manual' => (object) ($trip->checklist['manual'] ?? []),
                'rules' => $trip->document_rules + ['required' => [], 'optional' => []],
            ],
            'customer' => fn () => $trip->customer->only(['id', 'name', 'phone', 'email']),
            'readiness' => $facts,
            'travellers' => fn () => $trip->travellers->map(fn (Traveller $traveller) => $traveller->only(['id', 'name', 'ticket_name', 'relation', 'gender', 'phone', 'is_lead']) + [
                'born_on' => $traveller->born_on?->toDateString(), 'papers' => $traveller->documents->map(Present::paper(...))->all(),
            ])->all(),
            'types' => Destinations::documentTypes(),
            'deliveries' => fn () => $trip->deliveries()->with('sender')->latest('id')->get()->map(Present::delivery(...))->all(),
            'sending' => Inertia::optional(fn () => [
                'papers' => $pack->contents($trip), 'channels' => array_values(array_filter([filled($trip->customer->phone) ? 'whatsapp' : null, filled($trip->customer->email) ? 'email' : null])),
                'ask' => $pack->askText($trip), 'text' => "Hi {$trip->customer->firstName()}, your travel pack for {$trip->title} is ready. It has your itinerary, vouchers, tickets and emergency contacts.",
            ]),
        ]);
    }

    /** Which papers this trip asks for, what was ticked by hand, and the emergency contacts. */
    public function update(Request $request, Trip $trip): RedirectResponse
    {
        $types = Rule::enum(DocumentType::class);
        $data = $request->validate([
            'rules' => ['sometimes', 'array:required,optional'], 'rules.required' => ['array'], 'rules.required.*' => [$types], 'rules.optional' => ['array'], 'rules.optional.*' => [$types],
            'manual' => ['sometimes', 'array:type,done'], 'manual.type' => ['required_with:manual', $types], 'manual.done' => ['required_with:manual', 'boolean'],
            'own' => ['sometimes', 'array:key,done'], 'own.key' => ['required_with:own', Rule::in(['itinerary', 'emergency', 'terms'])], 'own.done' => ['required_with:own', 'boolean'],
            'emergency_contacts' => ['sometimes', 'array', 'max:8'], 'emergency_contacts.*.name' => ['required', 'string', 'max:120'], 'emergency_contacts.*.phone' => ['required', 'string', 'max:40'],
        ], ['emergency_contacts.*.name.required' => 'Write who this is.', 'emergency_contacts.*.phone.required' => 'Write the phone number.']);

        if (isset($data['rules'])) {
            $required = array_values(array_unique($data['rules']['required'] ?? []));
            $trip->document_rules = ['required' => $required, 'optional' => array_values(array_diff(array_unique($data['rules']['optional'] ?? []), $required))];
        }
        $checklist = $trip->checklist;
        foreach (['manual' => 'type', 'own' => 'key'] as $part => $name) {
            if (isset($data[$part])) {
                $key = $data[$part][$name];
                $checklist[$part] = $data[$part]['done'] ? ($checklist[$part] ?? []) + [$key => ['by' => $request->user()->id, 'at' => now()->toIso8601String()]] : array_diff_key($checklist[$part] ?? [], [$key => true]);
            }
        }
        $trip->fill(['checklist' => $checklist] + (isset($data['emergency_contacts']) ? ['emergency_contacts' => array_values($data['emergency_contacts'])] : []))->save();

        return $this->done('Saved.');
    }

    public function storeTraveller(Request $request, Trip $trip): RedirectResponse
    {
        $traveller = $trip->travellers()->create($this->traveller($request) + ['sort' => (int) $trip->travellers()->max('sort') + 1, 'is_lead' => $trip->travellers()->doesntExist()]);

        return $this->done("{$traveller->name} was added.");
    }

    public function updateTraveller(Request $request, Trip $trip, Traveller $traveller): RedirectResponse
    {
        abort_unless($traveller->trip_id === $trip->id, 404);
        $traveller->update($this->traveller($request));

        return $this->done('Saved.');
    }

    public function destroyTraveller(Trip $trip, Traveller $traveller, TravellerPapers $papers): RedirectResponse
    {
        abort_unless($traveller->trip_id === $trip->id, 404);
        if ($traveller->is_lead) {
            throw new UserFacing('The lead traveller cannot be removed. Change their name instead.');
        }
        $traveller->documents()->get()->each($papers->remove(...));
        $traveller->delete();

        return $this->done("{$traveller->name} was removed, with their papers.");
    }

    public function savePaper(Request $request, Trip $trip, Traveller $traveller, TravellerPapers $papers): RedirectResponse
    {
        abort_unless($traveller->trip_id === $trip->id, 404);
        $data = $request->validate([
            'type' => ['required', Rule::enum(DocumentType::class)], 'number' => ['nullable', 'string', 'max:60'], 'name_on_document' => ['nullable', 'string', 'max:160'], 'expires_on' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in(['missing', 'in_process', 'received'])], 'note' => ['nullable', 'string', 'max:500'], 'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:15360'],
            'message_id' => ['nullable', 'integer'], 'index' => ['required_with:message_id', 'integer', 'min:0'],
        ], ['file.mimes' => 'Add a PDF or a photo.', 'file.max' => 'The file can be up to 15 MB.']);
        $file = isset($data['message_id']) ? $this->chatFile($trip, (int) $data['message_id'], (int) $data['index']) : $request->file('file');
        $document = $papers->save($trip, $traveller, DocumentType::from($data['type']), array_filter($data, fn ($value, $key) => $key !== 'status' || $value !== null, ARRAY_FILTER_USE_BOTH), $file);

        return $this->done($document->isInHand() ? "{$document->type->label()} saved for {$traveller->name}." : 'Saved. It still counts as open until the paper is here.');
    }

    /** A photo or PDF this traveller sent in a chat. */
    private function chatFile(Trip $trip, int $messageId, int $index): array
    {
        $message = Message::query()->where('direction', 'in')
            ->whereHas('conversation', fn (Builder $q) => $q->where('customer_id', $trip->customer_id)->when($trip->lead_id, fn (Builder $or) => $or->orWhere('lead_id', $trip->lead_id)))
            ->findOrFail($messageId);
        $file = $message->attachments[$index] ?? abort(404);
        if (! isset($file['path']) || ! in_array($file['mime'], TravellerPapers::MIMES, true)) {
            throw new UserFacing('Only a photo or a PDF can be kept as a travel paper.');
        }

        return $file;
    }

    public function destroyPaper(Trip $trip, TravellerDocument $document, TravellerPapers $papers): RedirectResponse
    {
        abort_unless($document->trip_id === $trip->id, 404);
        Activity::log('document.removed', "{$document->type->label()} was removed from {$trip->title}.", $trip);
        $papers->remove($document);

        return $this->done('Removed.');
    }

    /** Opening someone's identity paper is written to the activity log. */
    public function file(Trip $trip, TravellerDocument $document): FileResponse
    {
        abort_unless($document->trip_id === $trip->id && $document->path !== null, 404);
        Activity::log('document.opened', "{$document->type->label()} of {$document->traveller->name} was opened.", $document);

        return Download::stored($document->path, $document->file_name);
    }

    public function review(Request $request, Trip $trip, TravellerDocument $document, TravellerPapers $papers): RedirectResponse
    {
        abort_unless($document->trip_id === $trip->id, 404);
        $data = $request->validate(['accept' => ['required', 'boolean'], 'note' => ['required_if:accept,false', 'nullable', 'string', 'max:500']], ['note.required_if' => 'Say what is wrong with it, so the traveller can send a better one.']);
        $papers->review($document->load('traveller'), (bool) $data['accept'], $data['note'] ?? null, $request->user());

        return $this->done($data['accept'] ? 'Marked as checked.' : 'Marked as rejected.');
    }

    public function ask(Request $request, Trip $trip, TravelPack $pack): RedirectResponse
    {
        $data = $request->validate(['text' => ['nullable', 'string', 'max:4000']]);
        $pack->askForMissing($trip->load(['customer', 'lead']), $data['text'] ?? null, $request->user());

        return $this->done("{$trip->customer->firstName()} was asked for the missing papers.");
    }

    /** Ask several travellers at once, each for their own missing papers. */
    public function askMany(Request $request, TravelPack $pack): RedirectResponse
    {
        $data = $request->validate(['trips' => ['required', 'array', 'min:1', 'max:50'], 'trips.*' => ['integer', 'exists:trips,id']], ['trips.required' => 'Pick at least one trip.']);
        $sent = 0;
        $failed = [];
        foreach (Trip::query()->with(['customer', 'lead'])->findMany($data['trips']) as $trip) {
            try {
                $pack->askForMissing($trip, null, $request->user());
                $sent++;
            } catch (UserFacing $problem) {
                $failed[] = "{$trip->customer->name}: {$problem->getMessage()}";
            }
        }
        if ($failed !== []) {
            throw new UserFacing(($sent > 0 ? "{$sent} asked. " : '').implode(' ', $failed));
        }

        return $this->done($sent === 1 ? 'One traveller was asked.' : "{$sent} travellers were asked.");
    }

    public function approve(Request $request, Trip $trip, TravelPack $pack): RedirectResponse
    {
        $pack->approve($trip, $request->user());

        return $this->done('The pack is approved. It can be sent now.');
    }

    public function send(Request $request, Trip $trip, TravelPack $pack): RedirectResponse
    {
        $data = $request->validate(['channel' => ['required', Rule::enum(Channel::class)], 'text' => ['nullable', 'string', 'max:4000']]);
        $pack->sendPack($trip->load(['customer', 'lead']), Channel::from($data['channel']), $data['text'] ?? null, $request->user());

        return $this->done("The travel pack is on its way to {$trip->customer->firstName()}.");
    }

    private function traveller(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'], 'ticket_name' => ['nullable', 'string', 'max:160'], 'relation' => ['nullable', 'string', 'max:60'], 'born_on' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', Rule::in(['female', 'male', 'other'])], 'phone' => ['nullable', 'string', 'max:30'],
        ], ['name.required' => 'Write the name as it is on the passport or ID.']);
    }

    private function row(Trip $trip, array $facts): array
    {
        return Present::trip($trip) + [
            'customer' => $trip->customer->only(['id', 'name']), 'state' => $facts['state'], 'percent' => $facts['percent'], 'received' => $facts['received'], 'of' => $facts['total'], 'owed' => $facts['total'] - $facts['received'],
            'fixes' => count(array_filter($facts['checks'], fn (array $check) => $check['level'] === 'stop')),
        ];
    }
}
