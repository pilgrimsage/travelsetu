<?php

namespace App\Http\Controllers\Public;

use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Services\Calendar\AppointmentDesk;
use App\Services\Calendar\SlotFinder;
use App\Support\Tenancy\PublicLink;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** One booked call. The traveller can say yes, move it or cancel it. */
class AppointmentPageController extends Controller
{
    public function __construct(private readonly PublicLink $links, private readonly SlotFinder $slots, private readonly AppointmentDesk $desk) {}

    public function show(Request $request, string $token): Response
    {
        $appointment = $this->links->record(Appointment::class, $token)->load('host');
        $request->validate(['day' => ['nullable', 'date_format:Y-m-d']]);
        $canChange = $this->canChange($appointment);

        return Inertia::render('public/Appointment', [
            'meta' => ['title' => "{$appointment->kindLabel()} with ".agency()->name, 'description' => $this->desk->when($appointment)],
            'token' => $token, 'canChange' => $canChange,
            'appointment' => [
                'kind' => $appointment->kindLabel(), 'starts_at' => $appointment->starts_at, 'ends_at' => $appointment->ends_at, 'status' => $appointment->status, 'link' => $canChange ? $appointment->meeting_link : null, 'host' => $appointment->host?->name,
                'place' => $appointment->kind === 'office_visit' ? implode(', ', agency()->addressLines()) : null,
            ],
            'days' => Inertia::optional(fn () => $canChange ? $this->slots->openDays(21) : []),
            'slots' => fn () => $canChange && $request->filled('day') ? $this->slots->offer(agency()->localTime($request->string('day'))) : [],
        ]);
    }

    public function update(Request $request, string $token): RedirectResponse
    {
        $appointment = $this->links->record(Appointment::class, $token);
        $data = $request->validate(['do' => ['required', Rule::in(['confirm', 'cancel', 'move'])], 'at' => ['required_if:do,move', 'nullable', 'date']], ['at.required_if' => 'Pick a time.']);
        if (! $this->canChange($appointment)) {
            throw new UserFacing('This appointment can no longer be changed here. Please write to us.');
        }

        if ($data['do'] === 'move') {
            $at = CarbonImmutable::parse($data['at']);
            $this->slots->mustBeOnOffer($at);
            $this->desk->move($appointment, $at);
        }
        $this->desk->answer($appointment, $data['do'] === 'cancel' ? 'cancelled' : 'confirmed');

        return redirect()->route('public.appointment', $token)->with('success', ['confirm' => 'Thank you. See you then.', 'cancel' => 'Your appointment is cancelled.', 'move' => 'Moved. See you then.'][$data['do']]);
    }

    private function canChange(Appointment $appointment): bool
    {
        return in_array($appointment->status, Appointment::HOLDING, true) && $appointment->starts_at->isFuture();
    }
}
