<?php

namespace App\Http\Controllers\App;

use App\Enums\Channel;
use App\Enums\LeadStatus;
use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Jobs\SendMessage;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\ItineraryVersion;
use App\Models\Lead;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Traveller;
use App\Models\User;
use App\Services\Ai\AiRunner;
use App\Services\Ai\InboxAssistant;
use App\Services\Calendar\SlotFinder;
use App\Services\Itineraries\ItineraryBuilder;
use App\Services\Leads\LeadRecord;
use App\Services\Leads\LeadStory;
use App\Services\Messaging\ChannelManager;
use App\Services\Messaging\Outbox;
use App\Services\Payments\Bookings;
use App\Services\Payments\Invoices;
use App\Services\Trips\Destinations;
use App\Services\Trips\TripDesk;
use App\Support\DateRange;
use App\Support\Download;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

class InboxController extends Controller
{
    private const FILTERS = ['channel', 'show', 'status', 'destination', 'agent', 'q'];

    public function __construct(private readonly ChannelManager $channels) {}

    public function index(Request $request, LeadRecord $record, LeadStory $story, Bookings $bookings): Response
    {
        $range = DateRange::fromRequest($request, 'all');
        $filters = array_map(fn ($value) => is_string($value) ? $value : null, $request->only(self::FILTERS)) + array_fill_keys(self::FILTERS, null);
        $take = min(300, max(40, $request->integer('take')));
        $chats = $this->query($range, $filters)->with(['lead', 'trip'])->orderByRaw('last_message_at is null, last_message_at desc')->limit($take + 1)->get();

        $picked = $request->integer('c') ? Conversation::query()->find($request->integer('c')) : null;
        if ($picked?->unread_count > 0 && $request->user()->accessLevel('inbox')->value >= 2) {
            $picked->update(['unread_count' => 0]);
            $chats->firstWhere('id', $picked->id)?->setAttribute('unread_count', 0);
        }
        $open = $picked ?? $chats->first();

        return Inertia::render('inbox/Index', [
            'range' => $range->toArray(),
            'filters' => $filters,
            'picked' => $picked !== null,
            'hasMore' => $chats->count() > $take,
            'chats' => $chats->take($take)->map(fn (Conversation $c) => Present::conversation($c) + [
                'lead' => $c->lead ? ['id' => $c->lead->id, 'destination' => $c->lead->destination, 'status' => $c->lead->status->value] : null, 'trip' => $c->trip?->only(['id', 'title']),
            ])->values(),
            'open' => fn () => $open ? $this->open($open, $request, $record, $story, $bookings) : null,
            'channels' => fn () => $this->channelList(),
            'unread' => fn () => Conversation::query()->where('unread_count', '>', 0)->count(),
            'options' => fn () => LeadController::options(),
            'templates' => fn () => MessageTemplate::query()->where('channel', 'whatsapp')->where('approval', 'approved')->where('body', 'not like', '%{update}%')->orderBy('name')->get(['id', 'name', 'body'])->map->only(['id', 'name', 'body']),
            'stamp' => fn () => $this->stamp(),
            'report' => Inertia::optional(fn () => $this->report()),
        ]);
    }

    /** A short answer the page asks for every few seconds. It reloads only when this changes. */
    public function poll(): JsonResponse
    {
        return response()->json(['stamp' => $this->stamp()]);
    }

    public function start(Request $request, Outbox $outbox): RedirectResponse
    {
        $data = $request->validate([
            'lead_id' => ['required_without:customer_id', 'nullable', 'integer', 'exists:leads,id'],
            'customer_id' => ['required_without:lead_id', 'nullable', 'integer', 'exists:customers,id'],
            'channel' => ['required', Rule::in(['whatsapp', 'email'])],
        ]);
        $channel = Channel::from($data['channel']);
        $chat = isset($data['lead_id'])
            ? $outbox->open(Lead::query()->findOrFail($data['lead_id']), $channel)
            : $outbox->openForCustomer(Customer::query()->findOrFail($data['customer_id']), $channel);
        if ($chat === null) {
            throw new UserFacing($channel === Channel::Email ? 'There is no email address for this person.' : 'There is no phone number for this person.');
        }

        return redirect()->route('inbox', ['c' => $chat->id]);
    }

    public function send(Request $request, Conversation $conversation, Outbox $outbox): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required_without_all:template_id,files', 'nullable', 'string', 'max:4000'],
            'subject' => ['nullable', 'string', 'max:200'],
            'template_id' => ['nullable', 'integer', 'exists:message_templates,id'],
            'files' => ['array', 'max:5'],
            'files.*' => ['file', 'max:15360', 'mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx,xls,xlsx'],
        ], ['body.required_without_all' => 'Write a message first.', 'files.*.mimes' => 'Send a picture, a PDF, or a Word or Excel file.', 'files.*.max' => 'Each file can be up to 15 MB.']);

        // Check the channel first, so files are not stored for a message that can't go out.
        $this->channels->for($conversation->channel);
        $files = array_map(fn ($file) => [
            'name' => TripDesk::cleanName($file), 'path' => TripDesk::store($file, "messages/{$conversation->id}"), 'mime' => $file->getMimeType(), 'size' => $file->getSize(),
        ], $request->file('files', []));

        $options = ['subject' => $data['subject'] ?? null];
        $body = trim((string) ($data['body'] ?? ''));
        if (isset($data['template_id'])) {
            $template = MessageTemplate::query()->findOrFail($data['template_id']);
            $options += ['template' => $template, 'values' => $values = $this->templateValues($conversation)];
            $body = $template->textWith($values);
        }

        // A file can go out without a word. Its name then stands in the chat.
        $outbox->send($conversation, $body ?: $files[0]['name'], 'user', $request->user(), $options + ['attachments' => $files]);

        return $this->done();
    }

    public function approveDraft(Request $request, Message $message, Outbox $outbox): RedirectResponse
    {
        abort_unless($message->isDraft(), 404);
        $data = $request->validate(['body' => ['nullable', 'string', 'max:4000']]);
        $chat = $message->conversation;
        // The words are still the AI's own unless someone changed them.
        $changed = filled($data['body'] ?? null) && trim($data['body']) !== trim((string) $message->body);
        $outbox->send($chat, $changed ? trim($data['body']) : (string) $message->body, $changed ? 'user' : 'ai', $request->user());
        $chat->update(['needs_human' => false, 'needs_human_reason' => null]);
        $chat->lead?->update(['needs_human' => false, 'needs_human_reason' => null]);

        return $this->done('Sent.');
    }

    public function discardDraft(Message $message): RedirectResponse
    {
        abort_unless($message->isDraft(), 404);
        $message->delete();

        return $this->done();
    }

    public function retry(Message $message): RedirectResponse
    {
        abort_unless($message->status === 'failed', 404);
        $message->update(['status' => 'queued', 'error' => null]);
        SendMessage::dispatch($message->id)->afterCommit();

        return $this->done('Trying again.');
    }

    public function update(Request $request, Conversation $conversation): RedirectResponse
    {
        $data = $request->validate([
            'is_starred' => ['sometimes', 'boolean'],
            'ai_mode' => ['sometimes', Rule::in(['auto', 'draft', 'off'])],
            'unread' => ['sometimes', 'boolean'],
        ]);
        if (($data['ai_mode'] ?? null) === 'auto' && ! agency()->allows('ai.auto')) {
            throw new UserFacing('Automatic replies are not part of your plan. AI still writes drafts for you.');
        }
        if (isset($data['unread'])) {
            $data['unread_count'] = $data['unread'] ? max(1, $conversation->unread_count) : 0;
            unset($data['unread']);
        }
        $conversation->update($data);

        // The open chat is marked read on every load, so "unread" goes back to the list.
        return isset($data['unread_count']) && $data['unread_count'] > 0 ? redirect()->route('inbox') : $this->done();
    }

    public function action(Request $request, Conversation $conversation, SlotFinder $slots, ItineraryBuilder $builder, Invoices $invoices): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['slots', 'discount', 'payment', 'human', 'resolved'])], 'reason' => ['nullable', 'string', 'max:255']]);
        $lead = $conversation->lead ?? throw new UserFacing('This chat has no lead.');

        return match ($data['action']) {
            'slots' => $this->offerSlots($lead, $slots),
            'discount' => $this->offerDiscount($request, $lead, $builder),
            'payment' => $this->sendPaymentLink($request, $conversation, $lead, $invoices),
            default => $this->needsPerson($conversation, $lead, $data['action'] === 'human', $data['reason'] ?? null),
        };
    }

    public function suggest(Conversation $conversation, InboxAssistant $assistant): JsonResponse
    {
        $draft = $assistant->suggest($conversation);
        $draft->delete();

        return response()->json(['text' => $draft->body, 'reason' => $draft->meta['reason'] ?? null]);
    }

    public function summary(Conversation $conversation, InboxAssistant $assistant): RedirectResponse
    {
        $assistant->summarise($conversation);

        return $this->done();
    }

    public function channel(Request $request, string $channel): RedirectResponse
    {
        $data = $request->validate(['auto' => ['required', 'boolean']]);
        $case = Channel::tryFrom($channel) ?? abort(404);
        $this->channels->setAutoReply($case, (bool) $data['auto']);

        return $this->done($data['auto'] ? "AI now answers {$case->label()} by itself." : "{$case->label()} now waits for a person. AI still writes a draft.");
    }

    public function file(Message $message, int $index): FileResponse
    {
        $file = $message->attachments[$index] ?? abort(404);
        abort_unless(isset($file['path']), 404);

        return Download::stored($file['path'], $file['name'] ?? 'file');
    }

    /* ------------------------------------------------------------- pieces */

    private function query(DateRange $range, array $filters): Builder
    {
        $query = Conversation::query()->whereNotNull('last_message_at');
        $range->onTime($query, 'conversations.last_message_at');
        filled($filters['channel']) && $query->where('channel', $filters['channel']);

        match ($filters['show']) {
            'unread' => $query->where('unread_count', '>', 0),
            'starred' => $query->where('is_starred', true),
            'human' => $query->where('needs_human', true),
            'suppliers' => $query->where('kind', 'supplier'),
            'mine' => $query->whereHas('lead', fn (Builder $q) => $q->where('assigned_to', auth()->id())),
            'calls' => $query->whereHas('lead.calls', fn (Builder $q) => $q->where('status', 'done')),
            default => null,
        };
        $statuses = [
            'open' => [LeadStatus::New, LeadStatus::InfoPending, LeadStatus::ReadyForItinerary], 'quoted' => [LeadStatus::ItinerarySent, LeadStatus::Negotiating],
            'booked' => [LeadStatus::Won], 'lost' => [LeadStatus::Lost, LeadStatus::Dormant],
        ][$filters['status'] ?? ''] ?? null;
        if ($statuses || filled($filters['destination']) || filled($filters['agent'])) {
            $query->whereHas('lead', function (Builder $q) use ($statuses, $filters) {
                $statuses && $q->whereIn('status', $statuses);
                filled($filters['destination']) && $q->where('destination', $filters['destination']);
                filled($filters['agent']) && ($filters['agent'] === 'none' ? $q->whereNull('assigned_to') : $q->where('assigned_to', (int) $filters['agent']));
            });
        }
        if (filled($filters['q'])) {
            $like = '%'.addcslashes(mb_substr($filters['q'], 0, 80), '%_\\').'%';
            $query->where(fn (Builder $q) => $q->whereLike('contact_name', $like)->orWhereLike('external_id', $like)
                ->orWhereHas('lead', fn (Builder $l) => $l->whereLike('name', $like)->orWhereLike('destination', $like)->orWhereLike('ref', $like))
                ->orWhereHas('messages', fn (Builder $m) => $m->whereLike('body', $like)));
        }

        return $query;
    }

    private function open(Conversation $chat, Request $request, LeadRecord $record, LeadStory $story, Bookings $bookings): array
    {
        $chat->load(['lead', 'trip']);
        $messages = $chat->messages()->with('user')->latest('id')->limit(min(500, max(80, $request->integer('messages'))))->get()->reverse()->values();
        $lead = $chat->lead;
        $draft = $messages->first(fn (Message $m) => $m->isDraft());
        $header = $lead ? $record->header($lead) : null;

        return Present::conversation($chat) + [
            'messages' => $messages->reject(fn (Message $m) => $m->isDraft())->map(Present::message(...))->values(),
            'draft' => $draft ? ['id' => $draft->id, 'body' => $draft->body, 'reason' => $draft->meta['reason'] ?? null] : null,
            'trip' => $chat->trip ? Present::trip($chat->trip) : null,
            'ai_summary' => $chat->summary, 'summarised_at' => $chat->summarised_at,
            'story' => $lead ? $story->summary($lead) : null,
            'lead' => $header,
            'proposal' => $lead && $lead->trip === null && ! $lead->status->isClosed() ? $bookings->proposal($lead) : null,
            'events' => $lead ? $lead->events()->with(['user', 'locker'])->latest('happened_at')->latest('id')->limit(6)->get()->map(Present::event(...)) : [],
            'options' => $lead ? $record->options($lead) : null,
            'papers' => $this->paperChoices($lead, $request->user()),
        ];
    }

    /** What a passport photo in the chat can be filed under. Null when there is no trip yet, or no right to do it. */
    private function paperChoices(?Lead $lead, User $user): ?array
    {
        $trip = $lead?->trip;
        if ($trip === null || $trip->cancelled_at !== null || $user->accessLevel('documents')->value < 2 || ! agency()->allows('documents')) {
            return null;
        }

        return [
            'trip' => $trip->only(['id', 'title']), 'types' => Destinations::documentTypes(),
            'travellers' => $trip->travellers()->with('documents')->orderBy('sort')->get()->map(fn (Traveller $t) => $t->only(['id', 'name']) + ['papers' => $t->documents->map(fn ($d) => ['type' => $d->type->value])->all()])->all(),
        ];
    }

    private function channelList(): array
    {
        $unread = Conversation::query()->where('unread_count', '>', 0)->groupBy('channel')->selectRaw('channel, count(*) as total')->toBase()->pluck('total', 'channel');

        $ai = app(AiRunner::class);
        $chatMode = $ai->skipped('chat') ? 'skip' : ($ai->isLive('chat') ? 'production' : 'testing');

        return array_map(function (Channel $channel) use ($unread, $chatMode) {
            $integration = $this->channels->integration($channel);

            return [
                'key' => $channel->value, 'label' => $channel->label(), 'unread' => (int) ($unread[$channel->value] ?? 0), 'status' => $integration?->status ?? 'disconnected',
                'chat_mode' => $chatMode, 'can_send' => $this->channels->canSend($channel), 'auto' => $this->channels->aiModeFor($channel) === 'auto',
            ];
        }, Channel::inbox());
    }

    /** How each channel does, counted from leads and chats. */
    private function report(): array
    {
        $chats = Conversation::query()->groupBy('channel')->selectRaw('channel, count(*) as total, count(case when unread_count > 0 then 1 end) as unread')->toBase()->get()->keyBy('channel');
        $leads = Lead::query()->groupBy('channel')->selectRaw("channel, count(*) as total, count(case when status = 'won' then 1 end) as won, coalesce(sum(case when status = 'won'), 0 then booked_amount end) as revenue")->toBase()->get()->keyBy('channel');

        return collect(Channel::inbox())->map(fn (Channel $c) => [
            'channel' => $c->value, 'chats' => (int) ($chats[$c->value]->total ?? 0), 'unread' => (int) ($chats[$c->value]->unread ?? 0), 'leads' => (int) ($leads[$c->value]->total ?? 0),
            'won' => (int) ($leads[$c->value]->won ?? 0), 'revenue' => (float) ($leads[$c->value]->revenue ?? 0),
        ])->sortByDesc('leads')->values()->all();
    }

    private function stamp(): string
    {
        $chats = Conversation::query()->selectRaw('max(updated_at) as at, coalesce(sum(unread_count), 0) as unread')->toBase()->first();

        return md5($chats->at.'|'.$chats->unread.'|'.Message::query()->max('updated_at').'|'.Message::query()->max('id'));
    }

    private function templateValues(Conversation $chat): array
    {
        return ['name' => $chat->lead?->firstName() ?? strtok((string) $chat->contact_name, ' ') ?: 'there', 'dest' => $chat->lead?->destination ?? 'your trip', 'agency' => agency()->name];
    }

    private function offerSlots(Lead $lead, SlotFinder $slots): RedirectResponse
    {
        $free = $slots->free(3, spread: true);
        if ($free->isEmpty()) {
            throw new UserFacing('There is no free time in your booking hours. Check them in Settings, Booking.');
        }
        $lines = $free->map(fn ($slot) => '• '.$slot->format('D j M, g:i A'))->implode("\n");

        return $this->done(null, ['text' => "Hi {$lead->firstName()}, would a quick free call help? These times are open:\n{$lines}\nTell me which one suits you, or pick one here: ".route('public.booking', agency()->form_key)]);
    }

    /** A copy of the current quote with 5% off, ready to check and send. */
    private function offerDiscount(Request $request, Lead $lead, ItineraryBuilder $builder): RedirectResponse
    {
        $quote = ItineraryVersion::query()->with('itinerary')->whereHas('itinerary', fn ($q) => $q->where('lead_id', $lead->id))->whereIn('status', ['sent', 'approved'])->latest('id')->first();
        if ($quote?->price_per_person === null) {
            throw new UserFacing('Send an itinerary with a price first. Then you can take 5% off it.');
        }
        if (($quote->discount_value ?? 0) > 0) {
            throw new UserFacing('This quote already has a discount.');
        }
        $version = $builder->save($quote, ['discount_type' => 'percent', 'discount_value' => 5, 'discount_reason' => 'Early booking', 'show_original_price' => true], $request->user());

        return redirect()->route('itineraries.show', $version)->with('success', '5% off for booking early is in this new version. Check it, then send it.');
    }

    private function sendPaymentLink(Request $request, Conversation $chat, Lead $lead, Invoices $invoices): RedirectResponse
    {
        $invoice = $lead->invoices()->whereIn('status', ['draft', 'sent'])->orderBy('due_on')->orderBy('id')->first()
            ?? throw new UserFacing('Confirm the booking first. That makes the advance invoice.');
        $invoices->send($invoice, $chat->channel, $request->user());

        return $this->done("The payment link for {$invoice->number} is on its way.");
    }

    private function needsPerson(Conversation $chat, Lead $lead, bool $needs, ?string $reason): RedirectResponse
    {
        $values = ['needs_human' => $needs, 'needs_human_reason' => $needs ? ($reason ?: 'Asked for by '.auth()->user()->name) : null];
        $chat->update($values);
        $lead->update($values);

        return $this->done($needs ? 'Marked for a person. Until someone answers, AI only writes drafts.' : 'Done. AI can help again.');
    }
}
