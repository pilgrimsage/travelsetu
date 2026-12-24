<?php

namespace App\Services\Calendar;

use App\Exceptions\UserFacing;
use App\Models\Appointment;
use App\Models\Message;
use App\Services\Leads\LeadTimeline;
use App\Services\Messaging\Outbox;
use Carbon\CarbonImmutable;

/** Calls and visits with travellers: book, move, answer and remind. */
class AppointmentDesk
{
    public const KINDS = ['whatsapp_call' => 'WhatsApp call', 'video_call' => 'Video call', 'phone_call' => 'Phone call', 'office_visit' => 'Office visit'];

    public const STATUSES = ['proposed', 'pending', 'confirmed', 'done', 'no_show', 'cancelled'];

    public function __construct(private readonly SlotFinder $slots, private readonly Outbox $outbox, private readonly LeadTimeline $timeline) {}

    /** @param array{title: string, kind: string, lead_id?: ?int, customer_id?: ?int, user_id?: ?int, meeting_link?: ?string, note?: ?string, tell?: bool} $data */
    public function book(CarbonImmutable $at, array $data): Appointment
    {
        $this->mustBeAhead($at);
        $tell = $data['tell'] ?? false;
        unset($data['tell']);
        $appointment = $this->slots->book($at, $data);
        if ($appointment->lead_id) {
            $this->timeline->add($appointment->lead_id, 'step', "{$appointment->kindLabel()} booked", $appointment->title.', '.$this->when($appointment), $appointment);
        }
        if ($tell && $appointment->lead) {
            $this->say($appointment, 'your '.$appointment->kindInWords().' is booked for '.$this->when($appointment).'. '.$this->links($appointment));
        }

        return $appointment;
    }

    public function move(Appointment $appointment, CarbonImmutable $at): void
    {
        $this->mustBeAhead($at);
        $this->slots->move($appointment, $at);
        $appointment->lead_id && $this->timeline->add($appointment->lead_id, 'step', "{$appointment->kindLabel()} moved", $this->when($appointment), $appointment);
    }

    public function answer(Appointment $appointment, string $status): void
    {
        $appointment->update(['status' => $status]);
        $words = ['confirmed' => 'confirmed', 'cancelled' => 'cancelled', 'done' => 'done', 'no_show' => 'missed by the traveller'][$status] ?? null;
        $words && $appointment->lead_id && $this->timeline->add($appointment->lead_id, 'step', "{$appointment->kindLabel()} {$words}", $this->when($appointment), $appointment);
    }

    public function remind(Appointment $appointment): Message
    {
        if ($appointment->starts_at->isPast() || in_array($appointment->status, ['done', 'cancelled', 'no_show'], true)) {
            throw new UserFacing('This appointment is over, so there is nothing to remind them of.');
        }

        return $this->say($appointment, null);
    }

    public function reminderText(Appointment $appointment): string
    {
        $at = $appointment->starts_at->setTimezone(agency()->timezone);
        $day = $at->isSameDay(agency()->now()) ? 'today' : ($at->isSameDay(agency()->now()->addDay()) ? 'tomorrow' : 'on '.$at->format('j M'));

        return "Hi {$appointment->lead->firstName()}, a reminder of our ".$appointment->kindInWords()." {$day} at {$at->format('g:i A')}. ".$this->links($appointment);
    }

    public function when(Appointment $appointment): string
    {
        return $appointment->starts_at->setTimezone(agency()->timezone)->format('D j M, g:i A');
    }

    private function links(Appointment $appointment): string
    {
        return ($appointment->meeting_link ? "Join here: {$appointment->meeting_link}. " : '').'Need another time? '.route('public.appointment', $appointment->token);
    }

    private function say(Appointment $appointment, ?string $text): Message
    {
        $lead = $appointment->lead ?? throw new UserFacing('This appointment is not linked to a lead, so there is nobody to write to.');
        [$message, $reason] = $this->outbox->reach($lead, $text === null ? $this->reminderText($appointment) : "Hi {$lead->firstName()}, {$text}", ['starts_ladder' => false]);

        return $message ?? throw new UserFacing($reason);
    }

    private function mustBeAhead(CarbonImmutable $at): void
    {
        if ($at->isPast()) {
            throw new UserFacing('Pick a time that has not passed.');
        }
    }
}
