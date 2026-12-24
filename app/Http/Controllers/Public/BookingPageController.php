<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Services\Calendar\AppointmentDesk;
use App\Services\Calendar\SlotFinder;
use App\Services\Leads\FormEnquiry;
use App\Support\Tenancy\PublicLink;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Travellers book a call here, in the hours the agency set. Also works inside another website. */
class BookingPageController extends Controller
{
    public function __construct(private readonly PublicLink $links, private readonly SlotFinder $slots) {}

    public function show(Request $request, string $key): Response
    {
        $agency = $this->links->agency('form_key', $key);
        $isOpen = $this->isOpen($agency);
        $request->validate(['day' => ['nullable', 'date_format:Y-m-d']]);

        return Inertia::render('public/Booking', [
            'meta' => ['title' => "Book a call with {$agency->name}", 'description' => 'Pick a day and a time that suits you.'],
            'formKey' => $key, 'open' => $isOpen, 'kinds' => $this->kinds(), 'minutes' => (int) $agency->setting('booking.slot_minutes'),
            'days' => $isOpen ? $this->slots->openDays(21) : [],
            'slots' => fn () => $isOpen && $request->filled('day') ? $this->slots->offer($agency->localTime($request->string('day'))) : [],
        ]);
    }

    public function store(Request $request, string $key, FormEnquiry $enquiries, AppointmentDesk $desk): JsonResponse
    {
        $agency = $this->links->agency('form_key', $key);
        abort_unless($this->isOpen($agency), 403, 'Booking is closed. Please call or write to us.');
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys($this->kinds()))], 'at' => ['required', 'date'], 'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[+\d][\d\s()-]{6,}$/'], 'email' => ['nullable', 'email', 'max:255'], 'note' => ['nullable', 'string', 'max:1000'], 'consent' => ['accepted'],
        ], ['at.required' => 'Pick a time.', 'name.required' => 'Type your name.', 'phone.required' => 'We need a phone number to call you.', 'phone.regex' => 'This does not look like a phone number.', 'consent.accepted' => 'Tick the box so we may write to you.']);
        if (filled($request->input('company_website'))) {
            return response()->json(['url' => route('public.booking', $key)]);
        }

        $at = CarbonImmutable::parse($data['at']);
        $this->slots->mustBeOnOffer($at);
        $person = ['name' => $data['name'], 'phone' => $data['phone'], 'email' => $data['email'] ?? null];
        $lead = $enquiries->openLead($person) ?? $enquiries->fromBooking($person + ['requests' => $data['note'] ?? null]);
        $appointment = $desk->book($at, [
            'title' => AppointmentDesk::KINDS[$data['kind']]." with {$data['name']}", 'kind' => $data['kind'], 'lead_id' => $lead->id, 'customer_id' => $lead->customer_id,
            'user_id' => $lead->assigned_to, 'status' => 'confirmed', 'note' => $data['note'] ?? null, 'tell' => true,
        ]);

        return response()->json(['url' => route('public.appointment', $appointment->token)]);
    }

    private function isOpen(Agency $agency): bool
    {
        return $agency->canWork() && $agency->allows('appointments') && $this->kinds() !== [];
    }

    /** @return array<string, string> */
    private function kinds(): array
    {
        return array_intersect_key(AppointmentDesk::KINDS, array_flip(agency()->setting('booking.meeting_types', [])));
    }
}
