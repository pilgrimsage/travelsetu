<?php

namespace App\Services\Trips;

use App\Enums\DocumentType;
use App\Exceptions\UserFacing;
use App\Models\Invoice;
use App\Models\Paper;
use App\Models\Traveller;
use App\Models\TravellerDocument;
use App\Models\Trip;
use App\Models\TripFile;
use App\Models\TripItem;
use App\Services\Itineraries\ItineraryDocument;
use App\Services\Leads\LeadTimeline;
use App\Services\Messaging\Outbox;
use App\Services\Payments\Ledger;
use App\Services\Payments\Papers;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;

/**
 * The traveller's own page for a trip. It opens with a private link and a one
 * time code. Travellers see their plan, bookings, payments and papers, never
 * costs or notes.
 */
class TravellerPortal
{
    private const CODE_MINUTES = 10;

    private const MAX_ATTEMPTS = 5;

    private const STAY_SIGNED_IN_HOURS = 12;

    /** Codes that can be asked for in ten minutes, so nobody can flood a traveller with messages. */
    private const MAX_CODES = 4;

    public function __construct(
        private readonly Outbox $outbox,
        private readonly TripReadiness $readiness,
        private readonly LeadTimeline $timeline,
        private readonly ItineraryDocument $document,
        private readonly TravelPack $pack,
        private readonly Papers $papers,
        private readonly Ledger $ledger,
    ) {}

    /** @return array{to: string, code: ?string} where it went, and the code itself in sandbox mode only */
    public function sendCode(Trip $trip): array
    {
        $lead = $trip->lead ?? throw new UserFacing('Please ask your travel agency to open this page for you.');
        if (! RateLimiter::attempt("trip-code:{$trip->id}", self::MAX_CODES, fn () => true, self::CODE_MINUTES * 60)) {
            throw new UserFacing('We already sent a few codes. Use the last one, or wait ten minutes and ask again.');
        }
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $trip->update(['portal_code_hash' => Hash::make($code), 'portal_code_expires_at' => now()->addMinutes(self::CODE_MINUTES), 'portal_code_attempts' => 0]);

        [$message, $reason] = $this->outbox->reach($lead, "Your code for {$trip->title} is {$code}. It works for ".self::CODE_MINUTES.' minutes. Do not share it.', [
            'subject' => 'Your one-time code', 'starts_ladder' => false, 'show_as' => 'One-time code for the trip page.',
        ]);
        if ($message === null) {
            throw new UserFacing($reason ?? 'The code could not be sent.');
        }

        return [
            'to' => $message->conversation->channel->label(),
            'code' => config('travelsetu.sandbox_tools') ? $code : null,
        ];
    }

    public function verify(Trip $trip, string $code): void
    {
        if ($trip->portal_code_hash === null || $trip->portal_code_expires_at === null || $trip->portal_code_expires_at->isPast()) {
            throw new UserFacing('This code has expired. Ask for a new one.');
        }
        // Counted in the database first, so many guesses at the same moment can't slip past the limit.
        if (Trip::query()->whereKey($trip->id)->where('portal_code_attempts', '<', self::MAX_ATTEMPTS)->increment('portal_code_attempts') === 0) {
            throw new UserFacing('Too many wrong codes. Ask for a new one.');
        }
        if (! Hash::check($code, $trip->portal_code_hash)) {
            throw new UserFacing('That code is not right. Please check and try again.');
        }

        $trip->update(['portal_code_hash' => null, 'portal_code_expires_at' => null, 'portal_code_attempts' => 0]);
        Session::regenerate();
        Session::put("portal.{$trip->id}", now()->addHours(self::STAY_SIGNED_IN_HOURS)->getTimestamp());
    }

    public function isOpen(Trip $trip): bool
    {
        return Session::get("portal.{$trip->id}", 0) > now()->getTimestamp();
    }

    public function present(Trip $trip): array
    {
        $trip->loadMissing([...TripReadiness::WITH, 'files', 'papers', 'payments', 'owner', 'itineraryVersion.itinerary']);
        $rules = $trip->document_rules + ['required' => [], 'optional' => []];
        $collects = agency()->allows('documents');
        $money = fn (float $amount) => agency()->money($amount, $trip->currency);
        $account = $this->ledger->summary($trip);

        return [
            'title' => $trip->title, 'ref' => $trip->ref, 'destination' => $trip->destination, 'status' => $trip->status->label(),
            'starts_on' => $trip->starts_on->toDateString(), 'ends_on' => $trip->ends_on->toDateString(), 'duration' => $trip->durationLabel(),
            'people' => $trip->people(), 'contact' => ['name' => $trip->owner?->name, 'phone' => agency()->support_phone, 'email' => agency()->support_email],
            'itinerary' => $trip->itineraryVersion ? $this->document->forTraveller($trip->itineraryVersion) : null,
            'itinerary_pdf' => $trip->itineraryVersion ? route('public.itinerary.pdf', $trip->itineraryVersion->token) : null,
            'signed' => $trip->itinerary_signed_at ? ['name' => $trip->itinerary_signed_name, 'at' => $trip->itinerary_signed_at->toIso8601String()] : null,
            'bookings' => $trip->items->where('status', '<>', 'cancelled')->map(fn (TripItem $item) => [
                'kind' => $item->kind->value, 'name' => $item->name, 'date' => $item->happensOn()?->toDateString(),
                'status' => $item->isConfirmed() ? 'Booked' : 'Being arranged', 'reference' => $item->isConfirmed() ? $item->reference : null,
            ])->values()->all(),
            'money' => [
                'total' => $money(Money::subtract($account['charged'], $account['credited'])), 'paid' => $money(Money::subtract($account['paid'], $account['sent_back'])),
                'left' => $account['balance'] > 0 ? $money($account['balance']) : null,
                'tcs' => $account['tcs'] > 0 ? $money($account['tcs']) : null,
            ],
            'invoices' => $trip->invoices->reject(fn (Invoice $i) => in_array($i->status->value, ['draft', 'cancelled'], true))->map(fn (Invoice $invoice) => [
                'number' => $invoice->number, 'title' => $invoice->title, 'amount' => agency()->money($invoice->amount, $invoice->currency),
                'due_on' => $invoice->due_on?->toDateString(), 'status' => $invoice->displayStatus(), 'url' => $invoice->isPaid() ? null : route('public.pay', $invoice->token),
            ])->values()->all(),
            'travellers' => ! $collects ? [] : $trip->travellers->map(fn (Traveller $traveller) => [
                'id' => $traveller->id, 'name' => $traveller->name, 'relation' => $traveller->relation,
                'documents' => collect([...$rules['required'], ...$rules['optional']])->map(function (string $type) use ($traveller, $rules) {
                    $document = $traveller->documents->first(fn (TravellerDocument $d) => $d->type->value === $type);

                    return [
                        'type' => $type, 'label' => DocumentType::from($type)->label(), 'required' => in_array($type, $rules['required'], true),
                        'expires' => DocumentType::from($type)->expires(), 'status' => $document?->status ?? 'missing', 'note' => $document?->status === 'rejected' ? $document->note : null,
                        'file_name' => $document?->file_name,
                    ];
                })->all(),
            ])->values()->all(),
            'files' => $trip->pack_sent_at === null ? [] : $trip->files->where('for_traveller', true)->map(fn (TripFile $file) => ['id' => $file->id, 'name' => $file->name, 'url' => $this->pack->fileLink($file)])->values()->all(),
            'papers' => $trip->papers->whereNull('voided_at')->map(fn (Paper $paper) => ['id' => $paper->id, 'name' => Papers::KINDS[$paper->kind], 'number' => $paper->number, 'url' => $this->papers->link($paper)])->values()->all(),
            'emergency_contacts' => $trip->emergency_contacts,
            'missing' => $collects ? $this->readiness->missingList($trip) : [],
        ];
    }

    /** The traveller types their name to approve the plan. */
    public function sign(Trip $trip, string $name): void
    {
        if ($trip->itinerary_signed_at !== null) {
            return;
        }
        $trip->update(['itinerary_signed_at' => now(), 'itinerary_signed_name' => $name]);
        $trip->lead && $this->timeline->add($trip->lead, 'agreed', 'Itinerary signed off', "Signed by {$name} on the trip page.", $trip, agreed: true);
    }

    public function requestChange(Trip $trip, string $text): void
    {
        $lead = $trip->lead ?? throw new UserFacing('Please call your travel agency for this change.');
        $lead->update(['needs_human' => true, 'needs_human_reason' => 'The traveller asked for a change on the trip page.']);
        $this->timeline->add($lead, 'chat', 'Asked for a change', $text, $trip);
    }

    /** @param array{number?: ?string, name_on_document?: ?string, expires_on?: ?string} $data */
    public function upload(Trip $trip, Traveller $traveller, DocumentType $type, UploadedFile $file, array $data): TravellerDocument
    {
        return app(TravellerPapers::class)->save($trip, $traveller, $type, $data + ['status' => 'received', 'from_traveller' => true], $file);
    }
}
