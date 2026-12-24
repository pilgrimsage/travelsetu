<?php

namespace App\Services\Itineraries;

use App\Enums\Channel;
use App\Enums\LeadStatus;
use App\Exceptions\UserFacing;
use App\Models\Itinerary;
use App\Models\ItineraryTemplate;
use App\Models\ItineraryVersion;
use App\Models\Lead;
use App\Models\Message;
use App\Models\PriceItem;
use App\Models\User;
use App\Services\Activity;
use App\Services\Leads\LeadTimeline;
use App\Services\Messaging\Outbox;
use App\Support\Sequence;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Writes itineraries for leads and keeps their versions.
 */
class ItineraryBuilder
{
    public function __construct(
        private readonly ItineraryPricing $pricing,
        private readonly Outbox $outbox,
        private readonly LeadTimeline $timeline,
    ) {}

    /** The master plan that fits a lead best, or null when none is for that place. */
    public function templateFor(Lead $lead): ?ItineraryTemplate
    {
        if (! $lead->destination) {
            return null;
        }
        $wanted = mb_strtolower($lead->destination);

        // A "Dubai + Maldives" plan does not fit someone who only asked for Dubai, so every place must match.
        $places = fn (ItineraryTemplate $t) => collect(preg_split('/[^\p{L}]+/u', mb_strtolower($t->destination)) ?: [])
            ->filter(fn (string $word) => mb_strlen($word) > 2 && $word !== 'and');

        return ItineraryTemplate::query()->masters()->where('is_admin_only', false)->get()
            ->filter(fn (ItineraryTemplate $t) => $places($t)->isNotEmpty() && $places($t)->every(fn (string $word) => str_contains($wanted, $word)))
            ->sortBy(fn (ItineraryTemplate $t) => abs($t->nights - ($lead->nights ?? $t->nights)))
            ->first();
    }

    public function start(ItineraryTemplate $template, Lead $lead, ?User $by = null): ItineraryVersion
    {
        return DB::transaction(function () use ($template, $lead, $by) {
            $content = $template->content;
            $people = max(1, $lead->people());
            $content['trip'] = [
                'name' => $lead->name,
                'travel_date' => $lead->travel_date?->toDateString(),
                'pickup' => $lead->pickup ?: ($content['trip']['pickup'] ?? ''),
                'drop' => $lead->drop_off ?: ($content['trip']['drop'] ?? ''),
                'hotel' => $lead->hotel_category ?: $template->hotel_category,
                'vehicle' => $content['trip']['vehicle'] ?? Design::vehicleFor($people),
            ];

            $itinerary = Itinerary::query()->create([
                'ref' => Sequence::reference('itinerary', 'IT'),
                'lead_id' => $lead->id,
                'template_id' => $template->id,
                'title' => $content['title'] ?? $template->name,
                'destination' => $template->destination,
                'nights' => $template->nights,
                'created_by' => $by?->id,
            ]);

            $price = $this->pricing->bestFor($template->destination, $template->nights, $content['trip']['hotel'], $lead->travel_date);
            $version = new ItineraryVersion([
                'itinerary_id' => $itinerary->id,
                'number' => 1,
                'content' => $content,
                'options' => ['design' => $template->design] + Design::defaultOptions(),
                'currency' => agency()->currency,
                'adults' => max(1, (int) $lead->adults),
                'children' => (int) $lead->children,
                'created_by' => $by?->id,
            ]);
            $this->usePrice($version, $price);
            $version->save();

            return $version->setRelation('itinerary', $itinerary->setRelation('lead', $lead));
        });
    }

    /**
     * Save changes. A draft is changed in place. Anything the traveller has
     * already received stays as it was and a new version is made.
     */
    public function save(ItineraryVersion $version, array $data, ?User $by = null): ItineraryVersion
    {
        return DB::transaction(function () use ($version, $data, $by) {
            $itinerary = $version->itinerary;
            $latest = $itinerary->versions()->orderByDesc('number')->lockForUpdate()->first();

            if (! $version->isEditable()) {
                $draft = $latest->isEditable() ? $latest : null;
                $fresh = $draft ?? $version->replicate(['token', 'sent_at', 'sent_via', 'viewed_at', 'views', 'approved_at', 'approved_by_name', 'change_request'])
                    ->fill(['number' => $latest->number + 1, 'status' => 'draft', 'views' => 0, 'valid_until' => null]);
                $fresh->created_by = $by?->id;
                $version = $fresh;
            }

            $version->fill(Arr::only($data, [
                'content', 'options', 'currency', 'adults', 'children', 'base_price', 'supplier_cost', 'price_item_id',
                'discount_type', 'discount_value', 'discount_reason', 'show_original_price',
            ]));
            if ($version->price_item_id && $version->isDirty('price_item_id')) {
                $this->usePrice($version, PriceItem::query()->where('status', 'approved')->findOrFail($version->price_item_id));
            }
            $this->pricing->apply($version);
            $version->save();

            $itinerary->update([
                'title' => $version->content['title'] ?? $itinerary->title,
                'nights' => max(0, count($version->content['days'] ?? []) - 1),
            ]);

            return $version->setRelation('itinerary', $itinerary);
        });
    }

    /** Reasons this version can't go to a traveller yet. */
    public function blockers(ItineraryVersion $version): array
    {
        $fields = $version->options['fields'] ?? [];
        $trip = $version->content['trip'] ?? [];
        $text = json_encode($version->content, JSON_UNESCAPED_UNICODE);

        return array_values(array_filter([
            empty($version->content['days']) ? 'Add at least one day.' : null,
            ($version->options['sections']['price'] ?? true) && ($fields['price'] ?? true) && ! $version->price_per_person
                ? 'There is no price for '.$version->itinerary->nights.' nights. Add one in Settings, Pricing, or type a price here.' : null,
            ($fields['pickup'] ?? true) && str_contains($text, '{{PICKUP}}') && blank($trip['pickup'] ?? null) ? 'The pickup point is empty.' : null,
            ($fields['drop'] ?? true) && str_contains($text, '{{DROP}}') && blank($trip['drop'] ?? null) ? 'The drop point is empty.' : null,
        ]));
    }

    /** Send the plan to the traveller as a link with the PDF attached. */
    public function send(ItineraryVersion $version, Channel $channel, ?string $text, User $by): Message
    {
        $lead = $version->itinerary->lead ?? throw new UserFacing('Choose who this itinerary is for first.');
        if ($blockers = $this->blockers($version)) {
            throw new UserFacing($blockers[0]);
        }
        $conversation = $this->outbox->open($lead, $channel)
            ?? throw new UserFacing($channel === Channel::Email ? 'This lead has no email address.' : 'This lead has no phone number.');

        return DB::transaction(function () use ($version, $lead, $conversation, $channel, $text, $by) {
            $itinerary = $version->itinerary;
            $validUntil = agency()->today()->addDays((int) agency()->setting('itinerary.quote_valid_days'));

            $itinerary->versions()->where('id', '<>', $version->id)->whereIn('status', ['sent', 'draft'])->update(['status' => 'replaced']);
            $version->update(['status' => $version->approved_at ? 'approved' : 'sent', 'sent_at' => now(), 'sent_via' => $channel->value, 'valid_until' => $validUntil]);

            $url = route('public.itinerary', $version->token);
            $body = trim(($text ?: $this->defaultText($version))."\n\n{$url}");
            $message = $this->outbox->send($conversation, $body, 'user', $by, [
                'subject' => "{$itinerary->title}, ".agency()->name,
                'attachments' => [['name' => "{$itinerary->ref}.pdf", 'url' => route('public.itinerary.pdf', $version->token), 'mime' => 'application/pdf']],
                'meta' => ['itinerary_version_id' => $version->id],
            ]);

            $lead->refresh();
            $lead->fill(['quoted_amount' => $version->total ?? $lead->quoted_amount, 'quote_valid_until' => $validUntil, 'package_name' => $itinerary->title]);
            if (in_array($lead->status, [LeadStatus::New, LeadStatus::InfoPending, LeadStatus::ReadyForItinerary, LeadStatus::Dormant], true)) {
                $lead->status = LeadStatus::ItinerarySent;
            }
            $lead->ai_suggestion = 'Quote sent. It is valid until '.$validUntil->format('j M').'. Follow up before then.';
            $lead->save();

            $this->timeline->add($lead, 'sent', "Itinerary version {$version->number} sent on {$channel->label()}",
                $itinerary->title.($version->total ? ', '.agency()->money($version->total, $version->currency).' in total' : ''), $version);

            if (($loss = $this->pricing->lossOn($version)) > 0) {
                Activity::log('itinerary.below_cost', "{$itinerary->ref} was sent ".agency()->money($loss).' below supplier cost.', $itinerary);
            }

            return $message;
        });
    }

    public function defaultText(ItineraryVersion $version): string
    {
        $lead = $version->itinerary->lead;

        return "Hi {$lead->firstName()}, here is your day by day plan for {$version->itinerary->title}. Open the link to see every day, approve it or ask for a change.";
    }

    /** Keep a version as a reusable copy, or write it into the shared master. */
    public function saveAsTemplate(ItineraryVersion $version, array $data, User $by): ItineraryTemplate
    {
        $content = Arr::except($version->content, ['trip']);

        if ($data['master'] ?? false) {
            $master = $version->itinerary->template ?? throw new UserFacing('This itinerary has no master to save into. Save it as a copy.');
            $this->mustBeAllowedToEditMaster($by);
            $master->update(['content' => $content, 'nights' => $version->itinerary->nights, 'design' => $version->options['design'] ?? $master->design]);
            Activity::log('itinerary.master_changed', "{$by->name} changed the master plan {$master->name}.", $master);

            return $master;
        }

        $this->mustHaveRoom();

        return ItineraryTemplate::query()->create([
            'name' => $version->itinerary->title,
            'nickname' => $data['nickname'],
            'kind' => 'copy',
            'source_id' => $version->itinerary->template_id,
            'category' => $data['category'] ?? null,
            'is_favourite' => $data['is_favourite'] ?? false,
            'customer_id' => $data['customer_id'] ?? null,
            'lead_id' => $data['lead_id'] ?? null,
            'destination' => $version->itinerary->destination,
            'nights' => $version->itinerary->nights,
            'hotel_category' => $version->content['trip']['hotel'] ?? null,
            'design' => $version->options['design'] ?? 'journal',
            'content' => $version->content,
            'created_by' => $by->id,
        ]);
    }

    /**
     * How many templates of its own the agency has and how many its plan
     * allows. The ready-made plans that come with every account are free.
     *
     * @return array{used: int, of: ?int}
     */
    public function room(): array
    {
        return ['used' => ItineraryTemplate::query()->where('is_ready_made', false)->count(), 'of' => agency()->limit('itinerary_templates')];
    }

    public function mustHaveRoom(): void
    {
        $room = $this->room();
        if ($room['of'] !== null && $room['used'] >= $room['of']) {
            throw new UserFacing("Your plan has room for {$room['of']} templates of your own. Remove one, or move to a bigger plan.");
        }
    }

    public function mustBeAllowedToEditMaster(User $user): void
    {
        $level = $user->accessLevel('itineraries')->value;
        $needed = agency()->setting('itinerary.who_can_save_master') === 'anyone' ? 2 : 3;
        if ($level < $needed) {
            throw new UserFacing('Only an admin can change a master plan. Save a copy instead.');
        }
    }

    /** The traveller pressed "Approve" on the shared page. */
    public function approve(ItineraryVersion $version, string $name): void
    {
        if ($version->status === 'replaced') {
            throw new UserFacing('A newer version of this plan exists. Ask us for the latest link.');
        }
        if ($version->isExpired()) {
            throw new UserFacing('This quote has expired. Ask us for a fresh price.');
        }
        if ($version->approved_at !== null) {
            return;
        }

        DB::transaction(function () use ($version, $name) {
            $version->update(['status' => 'approved', 'approved_at' => now(), 'approved_by_name' => $name, 'change_request' => null]);
            $lead = $version->itinerary->lead;
            $lead->fill([
                'status' => $lead->status === LeadStatus::Won ? LeadStatus::Won : LeadStatus::Negotiating,
                'needs_human' => true, 'needs_human_reason' => 'The traveller approved the itinerary. Confirm the booking.',
                'ai_suggestion' => 'The plan is approved. Confirm the booking to send the advance payment link.',
            ])->save();
            $this->timeline->add($lead, 'agreed', "Itinerary version {$version->number} approved", "Approved by {$name} on the itinerary page.", $version, agreed: true);
        });
    }

    public function requestChange(ItineraryVersion $version, string $text): void
    {
        DB::transaction(function () use ($version, $text) {
            $version->update(['change_request' => $text]);
            $lead = $version->itinerary->lead;
            $lead->fill(['needs_human' => true, 'needs_human_reason' => 'The traveller asked for a change in the itinerary.'])->save();
            $this->timeline->add($lead, 'chat', 'Asked for a change in the itinerary', $text, $version);
        });
    }

    private function usePrice(ItineraryVersion $version, ?PriceItem $price): void
    {
        if ($price !== null) {
            $version->price_item_id = $price->id;
            $version->base_price = $price->price;
            $version->supplier_cost = $price->supplier_cost;
            $version->currency = $price->currency;
        }
        $this->pricing->apply($version);
    }
}
