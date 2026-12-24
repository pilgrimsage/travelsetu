<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Services\Calendar\AppointmentDesk;
use App\Services\Calendar\SlotFinder;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AppointmentController extends Controller
{
    /** The slots of one day, and the next free ones. */
    public function slots(Request $request, SlotFinder $slots): JsonResponse
    {
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json([
            'day' => isset($data['date']) ? $slots->day(agency()->localTime($data['date'])) : [],
            'next' => $slots->free(6, spread: true)->map(fn (CarbonImmutable $slot) => ['at' => $slot->toIso8601String(), 'label' => $slot->format('D j M, g:i A')])->all(),
        ]);
    }

    public function store(Request $request, AppointmentDesk $desk): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'kind' => ['required', Rule::in(array_keys(AppointmentDesk::KINDS))],
            'starts_at' => ['required', 'date'],
            'lead_id' => ['nullable', 'integer', 'exists:leads,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'user_id' => ['nullable', Rule::exists('users', 'id')->where('agency_id', agency()->id)->where('is_active', true)],
            'meeting_link' => ['nullable', 'url:https', 'max:500'],
            'note' => ['nullable', 'string', 'max:1000'],
            'tell' => ['boolean'],
        ], ['starts_at.required' => 'Pick a time.']);
        $appointment = $desk->book(CarbonImmutable::parse($data['starts_at']), ['user_id' => $data['user_id'] ?? $request->user()->id, 'status' => 'confirmed'] + $data);

        return $this->done('Booked for '.$desk->when($appointment).'.');
    }

    public function update(Request $request, Appointment $appointment, AppointmentDesk $desk): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(AppointmentDesk::STATUSES)],
            'starts_at' => ['sometimes', 'date'],
            'meeting_link' => ['sometimes', 'nullable', 'url:https', 'max:500'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);
        isset($data['starts_at']) && $desk->move($appointment, CarbonImmutable::parse($data['starts_at']));
        isset($data['status']) && $desk->answer($appointment, $data['status']);
        $appointment->update(array_intersect_key($data, ['meeting_link' => 1, 'note' => 1]));

        return $this->done('Appointment updated.');
    }

    public function remind(Appointment $appointment, AppointmentDesk $desk): RedirectResponse
    {
        $desk->remind($appointment);

        return $this->done('The reminder was sent.');
    }
}
