<?php

namespace App\Http\Controllers\Public;

use App\Enums\DocumentType;
use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Services\Itineraries\Design;
use App\Services\Trips\TravellerPortal;
use App\Support\Tenancy\PublicLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Inertia\Inertia;
use Inertia\Response;

/** The traveller's own trip page. It opens with the private link and a one-time code. */
class TripPageController extends Controller
{
    public function __construct(private readonly PublicLink $links, private readonly TravellerPortal $portal) {}

    public function show(string $token): Response
    {
        $trip = $this->links->record(Trip::class, $token, 'portal_token');
        $isOpen = $this->portal->isOpen($trip);
        $isPreview = ! $isOpen && $this->links->isTeam();

        return Inertia::render('public/Trip', [
            'meta' => ['title' => 'Your trip with '.agency()->name, 'description' => 'Your plan, bookings, payments and papers in one place.'],
            'token' => $token, 'preview' => $isPreview,
            'trip' => fn () => $isOpen || $isPreview ? $this->portal->present($trip) : null,
            'looks' => $isOpen || $isPreview ? Design::ALL : null,
        ]);
    }

    public function code(string $token): RedirectResponse
    {
        $sent = $this->portal->sendCode($this->links->record(Trip::class, $token, 'portal_token'));

        return $this->done("We sent a code by {$sent['to']}.", ['sent_to' => $sent['to'], 'code' => $sent['code']]);
    }

    public function verify(Request $request, string $token): RedirectResponse
    {
        $trip = $this->links->record(Trip::class, $token, 'portal_token');
        $request->merge(['code' => preg_replace('/\D+/', '', (string) $request->input('code'))]);
        $data = $request->validate(['code' => ['required', 'digits:6']], ['code.*' => 'Type the 6 digits.']);
        $this->portal->verify($trip, $data['code']);

        return redirect()->route('public.trip', $token);
    }

    public function sign(Request $request, string $token): RedirectResponse
    {
        $trip = $this->open($token);
        $data = $request->validate(['name' => ['required', 'string', 'min:3', 'max:120'], 'agree' => ['accepted']], ['name.*' => 'Type your full name.', 'agree.accepted' => 'Tick the box to sign.']);
        $this->portal->sign($trip, $data['name']);

        return $this->done('Thank you. Your plan is signed.');
    }

    public function change(Request $request, string $token): RedirectResponse
    {
        $trip = $this->open($token);
        $data = $request->validate(['text' => ['required', 'string', 'max:1000']], ['text.required' => 'Tell us what to change.']);
        $this->portal->requestChange($trip, $data['text']);

        return $this->done('We have your message and will write back soon.');
    }

    public function upload(Request $request, string $token): RedirectResponse
    {
        $trip = $this->open($token);
        abort_unless(agency()->allows('documents'), 404);
        $data = $request->validate([
            'traveller' => ['required', Rule::exists('travellers', 'id')->where('trip_id', $trip->id)], 'type' => ['required', new Enum(DocumentType::class)],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:15360'],
            'number' => ['nullable', 'string', 'max:40'], 'name_on_document' => ['nullable', 'string', 'max:120'], 'expires_on' => ['nullable', 'date_format:Y-m-d', 'after:today'],
        ], ['file.required' => 'Choose a photo or a PDF.', 'file.mimes' => 'Use a photo or a PDF.', 'file.max' => 'The file can be up to 15 MB.', 'expires_on.after' => 'This paper has expired. Please send a valid one.']);
        $this->portal->upload($trip, $trip->travellers()->findOrFail($data['traveller']), DocumentType::from($data['type']), $request->file('file'), $data);

        return $this->done('We have it. Thank you.');
    }

    /** Only the traveller may sign or send papers, not the team in a preview. */
    private function open(string $token): Trip
    {
        $trip = $this->links->record(Trip::class, $token, 'portal_token');
        if (! $this->portal->isOpen($trip)) {
            throw new UserFacing('This page was open for too long. Ask for a new code.');
        }

        return $trip;
    }
}
