<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\ItineraryVersion;
use App\Services\Itineraries\Design;
use App\Services\Itineraries\ItineraryBuilder;
use App\Services\Itineraries\ItineraryDocument;
use App\Services\Itineraries\ItineraryExporter;
use App\Services\Leads\LeadTimeline;
use App\Support\Tenancy\PublicLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** The itinerary as the traveller sees it: read it, approve it or ask for a change. */
class ItineraryPageController extends Controller
{
    public function __construct(private readonly PublicLink $links, private readonly ItineraryDocument $document, private readonly LeadTimeline $timeline) {}

    public function show(Request $request, string $token): Response
    {
        $version = $this->version($token);
        $this->links->isVisitor($request) && $this->count($version);
        $doc = $this->document->forTraveller($version);
        $lead = $version->itinerary->lead;

        return Inertia::render('public/Itinerary', [
            'meta' => ['title' => $doc['title'], 'description' => $doc['duration'].($doc['route'] ? ", {$doc['route']}" : ''), 'image' => $doc['cover']],
            'doc' => $doc, 'look' => Design::ALL[$doc['design']] ?? Design::ALL['journal'],
            'plan' => [
                'token' => $version->token, 'status' => $version->status, 'expired' => $version->isExpired(), 'valid_until' => $version->valid_until?->toDateString(),
                'approved_at' => $version->approved_at, 'approved_by' => $version->approved_by_name, 'change_request' => $version->change_request, 'newer' => $this->newer($version),
            ],
            'name' => $lead?->name,
            'pay' => $this->openInvoice($version),
            'preview' => $this->links->isTeam(),
        ]);
    }

    public function pdf(string $token, ItineraryExporter $exporter): FileResponse
    {
        return $exporter->download($this->document->forTraveller($this->version($token)), 'pdf', inline: true);
    }

    public function approve(Request $request, string $token, ItineraryBuilder $builder): RedirectResponse
    {
        $version = $this->version($token);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'agree' => ['accepted']], ['name.required' => 'Type your full name.', 'agree.accepted' => 'Tick the box to approve.']);
        $builder->approve($version, $data['name']);

        return $this->done('Thank you. We have your approval.');
    }

    public function change(Request $request, string $token, ItineraryBuilder $builder): RedirectResponse
    {
        $version = $this->version($token);
        $data = $request->validate(['text' => ['required', 'string', 'max:1000']], ['text.required' => 'Tell us what to change.']);
        $builder->requestChange($version, $data['text']);

        return $this->done('We have your message and will send you a new version.');
    }

    /** A draft has not been sent, so only the agency may look at it. */
    private function version(string $token): ItineraryVersion
    {
        $version = $this->links->record(ItineraryVersion::class, $token)->load('itinerary.lead');
        abort_if($version->status === 'draft' && ! $this->links->isTeam(), 404);

        return $version;
    }

    private function count(ItineraryVersion $version): void
    {
        if ($version->views === 0 && $version->itinerary->lead) {
            $this->timeline->add($version->itinerary->lead, 'step', "Opened itinerary version {$version->number}", source: $version);
        }
        $version->forceFill(['views' => $version->views + 1, 'viewed_at' => now()])->saveQuietly();
    }

    private function newer(ItineraryVersion $version): ?string
    {
        $latest = $version->itinerary->versions()->whereIn('status', ['sent', 'approved'])->where('number', '>', $version->number)->latest('number')->first();

        return $latest ? route('public.itinerary', $latest->token) : null;
    }

    /** Once the booking is confirmed, the first open invoice can be paid from here. */
    private function openInvoice(ItineraryVersion $version): ?array
    {
        $invoice = Invoice::query()->where('status', 'sent')->whereHas('trip', fn ($q) => $q->where('itinerary_version_id', $version->id))->orderBy('id')->first();

        return $invoice ? ['title' => $invoice->title, 'amount' => $invoice->amount, 'currency' => $invoice->currency, 'due_on' => $invoice->due_on?->toDateString(), 'url' => route('public.pay', $invoice->token)] : null;
    }
}
