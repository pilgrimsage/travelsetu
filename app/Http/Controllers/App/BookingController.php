<?php

namespace App\Http\Controllers\App;

use App\Enums\Channel;
use App\Enums\TripItemKind;
use App\Enums\TripStatus;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Http\Requests\TripItemRequest;
use App\Models\Trip;
use App\Models\TripFile;
use App\Models\TripItem;
use App\Models\User;
use App\Services\Payments\Bookings;
use App\Services\Payments\Ledger;
use App\Services\Payments\ProfitSheet;
use App\Services\Trips\SupplierDesk;
use App\Services\Trips\TravelPack;
use App\Services\Trips\TripDesk;
use App\Services\Trips\TripFolder;
use App\Support\Download;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** Trips whose advance is paid, and every hotel, car and permit they need. */
class BookingController extends Controller
{
    private const FILE_TYPES = ['ticket', 'hotel', 'permit', 'insurance', 'supplier', 'internal', 'other'];

    public function index(Request $request): Response
    {
        $show = in_array($request->query('show'), ['pending', 'done', 'tour', 'waiting', 'finished'], true) ? $request->query('show') : 'all';
        $search = trim((string) $request->query('q'));

        return Inertia::render('bookings/Index', [
            'show' => $show, 'q' => $search,
            'amounts' => fn () => collect(['all', 'pending', 'done', 'tour', 'waiting', 'finished'])->mapWithKeys(fn ($key) => [$key => $this->group($key)->count()]),
            'trips' => fn () => $this->group($show)->with(['customer', 'owner', 'items.files'])
                ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereLike('title', "%{$search}%")->orWhereLike('ref', "%{$search}%")->orWhereHas('customer', fn (Builder $q) => $q->whereLike('name', "%{$search}%"))))
                ->orderBy('starts_on', $show === 'finished' ? 'desc' : 'asc')->paginate(12)->withQueryString()->through($this->row(...)),
        ]);
    }

    public function show(Request $request, Trip $trip, TravelPack $pack, TripFolder $folder, Ledger $ledger, ProfitSheet $profit): Response
    {
        $user = $request->user();
        $sees = fn (string $page, int $level) => $user->accessLevel($page)->value >= $level;
        $trip->load(['customer', 'owner', 'lead', 'items.files']);

        return Inertia::render('bookings/Show', [
            'trip' => fn () => Present::trip($trip) + [
                'wants' => (object) $trip->wants, 'requests' => $trip->requests, 'owner' => Present::person($trip->owner), 'emergency_contacts' => $trip->emergency_contacts,
                'cancelled_at' => $trip->cancelled_at, 'cancel_reason' => $trip->cancel_reason, 'portal' => route('public.trip', $trip->portal_token),
            ],
            'customer' => fn () => $trip->customer->only(['id', 'name', 'phone', 'email']) + ['source' => $trip->lead?->source ?: $trip->lead?->channel->label()],
            'items' => fn () => $trip->items->map(fn (TripItem $item) => Present::item($item, $sees('bookings', 2)))->all(),
            'files' => fn () => $trip->files()->oldest('id')->get()->map(Present::file(...))->all(),
            'account' => fn () => $sees('payments', 1) ? $ledger->summary($trip) + ['invoices' => $trip->invoices()->get()->map(Present::invoice(...))->all()] : null,
            'profit' => fn () => $sees('payments', 3) ? array_intersect_key($profit->for($trip), array_flip(['cost', 'sell', 'keep', 'margin', 'has_cost', 'mode'])) : null,
            'catalogue' => TripItemKind::catalogue(),
            'team' => fn () => User::query()->where('is_active', true)->orderBy('name')->get()->map(Present::person(...))->all(),
            'deliveries' => fn () => $trip->deliveries()->with('sender')->latest('id')->limit(20)->get()->map(Present::delivery(...))->all(),
            'sending' => Inertia::optional(fn () => ['text' => $pack->detailsText($trip), 'papers' => $pack->contents($trip), 'channels' => $this->channelsFor($trip)]),
            'folder' => Inertia::optional(fn () => $folder->open($trip, $user)),
        ]);
    }

    /** What the traveller asked for, and who looks after the trip. */
    public function update(Request $request, Trip $trip): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:180'], 'wants' => ['sometimes', 'array:meal,guide,hotel,budget,flight,vehicle,room'], 'wants.*' => ['nullable', 'string', 'max:120'],
            'requests' => ['sometimes', 'nullable', 'string', 'max:2000'], 'starts_on' => ['sometimes', 'required', 'date'], 'ends_on' => ['sometimes', 'required', 'date', 'after_or_equal:starts_on'],
            'adults' => ['sometimes', 'required', 'integer', 'min:1', 'max:200'], 'children' => ['sometimes', 'required', 'integer', 'min:0', 'max:100'],
            'owner_id' => ['sometimes', 'required', Rule::exists('users', 'id')->where('agency_id', agency()->id)->where('is_active', true)],
        ], ['ends_on.after_or_equal' => 'The trip cannot end before it starts.']);
        if (isset($data['wants'])) {
            $data['wants'] = array_filter($data['wants'], filled(...));
        }
        $trip->update($data);

        return $this->done('Saved.');
    }

    public function storeItem(TripItemRequest $request, Trip $trip, TripDesk $desk): RedirectResponse
    {
        $item = $desk->saveItem($trip, $request->item());

        return $this->done("{$item->kind->label()} added.");
    }

    public function updateItem(TripItemRequest $request, Trip $trip, TripItem $item, TripDesk $desk): RedirectResponse
    {
        abort_unless($item->trip_id === $trip->id, 404);
        $desk->saveItem($trip, $request->item(), $item);

        return $this->done($item->isConfirmed() ? "{$item->name} is booked." : 'Saved.');
    }

    public function destroyItem(Trip $trip, TripItem $item, TripDesk $desk): RedirectResponse
    {
        abort_unless($item->trip_id === $trip->id, 404);
        $desk->removeItem($item);

        return $this->done('Removed.');
    }

    /** Email the supplier. Without a text the standard request is sent. */
    public function ask(Request $request, Trip $trip, TripItem $item, SupplierDesk $suppliers): RedirectResponse
    {
        abort_unless($item->trip_id === $trip->id, 404);
        $data = $request->validate(['email' => ['nullable', 'email', 'max:180'], 'text' => ['nullable', 'string', 'max:4000']]);
        filled($data['email'] ?? null) && $item->update(['vendor_email' => $data['email']]);
        $suppliers->ask($item->load('trip.customer'), $data['text'] ?? null, $request->user());

        return $this->done('The supplier was asked. Their answer comes to the inbox.');
    }

    public function storeFile(Request $request, Trip $trip, TripDesk $desk): RedirectResponse
    {
        $data = $request->validate([
            'files' => ['required', 'array', 'max:10'], 'files.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:15360'],
            'category' => ['required', Rule::in(self::FILE_TYPES)], 'item_id' => ['nullable', 'integer'],
        ], ['files.*.mimes' => 'Only PDF files and photos can be added.', 'files.*.max' => 'Each file can be up to 15 MB.']);
        foreach ($data['files'] as $file) {
            $desk->addFile($trip, $file, $data['category'], $data['item_id'] ?? null, $request->user());
        }

        return $this->done(count($data['files']) === 1 ? 'File added.' : count($data['files']).' files added.');
    }

    public function destroyFile(Trip $trip, TripFile $file, TripDesk $desk): RedirectResponse
    {
        abort_unless($file->trip_id === $trip->id, 404);
        $desk->removeFile($file);

        return $this->done('File removed.');
    }

    public function file(Request $request, Trip $trip, TripFile $file): FileResponse
    {
        abort_unless($file->trip_id === $trip->id, 404);

        return Download::stored($file->path, $file->fileName(), $request->boolean('download'));
    }

    public function send(Request $request, Trip $trip, TravelPack $pack): RedirectResponse
    {
        $data = $request->validate([
            'audience' => ['required', Rule::in(['traveller', 'team', 'other'])], 'message' => ['required', 'string', 'max:4000'], 'items' => ['array', 'max:40'], 'items.*' => ['string', 'max:60'],
            'channel' => ['required_if:audience,traveller', 'nullable', Rule::enum(Channel::class)], 'email' => ['required_if:audience,other', 'nullable', 'email', 'max:180'],
            'user_id' => ['required_if:audience,team', 'nullable', Rule::exists('users', 'id')->where('agency_id', agency()->id)->where('is_active', true)],
        ], ['message.required' => 'Write a message first.', 'email.required_if' => 'Type an email address.', 'user_id.required_if' => 'Pick a colleague.', 'channel.required_if' => 'Pick how it should go.']);
        $delivery = $pack->sendDetails($trip->load(['customer', 'lead']), $data, $request->user());

        return $this->done("Sent to {$delivery->recipient}.");
    }

    public function cancel(Request $request, Trip $trip, Bookings $bookings): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']], ['reason.required' => 'Say why it is cancelled.']);
        abort_if($trip->status === TripStatus::Cancelled, 422, 'This trip is already cancelled.');
        $bookings->cancel($trip, $data['reason'], $request->user());

        return $this->done('The trip is cancelled. Unpaid invoices are closed. Record a refund in Payments if you give money back.');
    }

    private function group(string $key): Builder
    {
        $open = fn (Builder $q) => $q->whereNotIn('status', ['confirmed', 'cancelled']);

        return match ($key) {
            'pending' => Trip::query()->active()->where(fn (Builder $q) => $q->whereHas('items', $open)->orWhereDoesntHave('items')),
            'done' => Trip::query()->active()->whereHas('items')->whereDoesntHave('items', $open),
            'tour' => Trip::query()->where('status', TripStatus::Travelling),
            'waiting' => Trip::query()->where('status', TripStatus::AwaitingAdvance),
            'finished' => Trip::query()->where('status', TripStatus::Completed),
            default => Trip::query()->active(),
        };
    }

    private function row(Trip $trip): array
    {
        $items = $trip->items->where('status', '<>', 'cancelled');

        return Present::trip($trip) + [
            'customer' => $trip->customer->only(['id', 'name']), 'owner' => Present::person($trip->owner), 'done' => $items->filter->isConfirmed()->count(), 'of' => $items->count(),
            'items' => $items->map(fn (TripItem $item) => ['id' => $item->id, 'kind' => $item->kind->value, 'name' => $item->name, 'vendor' => $item->vendor, 'reference' => $item->reference, 'status' => $item->status, 'on' => $item->happensOn()?->toDateString(), 'files' => $item->files->count()])->values()->all(),
        ];
    }

    /** @return array<int, string> Ways to reach this traveller. */
    private function channelsFor(Trip $trip): array
    {
        return array_values(array_filter([filled($trip->customer->phone) ? Channel::WhatsApp->value : null, filled($trip->customer->email) ? Channel::Email->value : null]));
    }
}
