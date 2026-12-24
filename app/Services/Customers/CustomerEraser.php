<?php

namespace App\Services\Customers;

use App\Enums\InvoiceStatus;
use App\Enums\TripStatus;
use App\Exceptions\UserFacing;
use App\Models\ActivityLog;
use App\Models\Appointment;
use App\Models\CalendarEvent;
use App\Models\Call;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\ItineraryTemplate;
use App\Models\ItineraryVersion;
use App\Models\Lead;
use App\Models\LeadTransfer;
use App\Models\Message;
use App\Models\Referral;
use App\Models\Review;
use App\Models\Task;
use App\Models\TeamMessage;
use App\Models\User;
use App\Services\Activity;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Takes a person out of the CRM when they ask for it. Trips, invoices,
 * payments and the proof that they agreed to the terms stay, because tax law
 * wants them kept. So does the PAN of someone who paid TCS. Everything else that tells who they were goes: chats,
 * identity papers, call recordings, contact details, and their name in notes,
 * tasks and logs.
 */
class CustomerEraser
{
    public function __construct(private readonly TenantContext $context) {}

    public function forget(Customer $customer, User $by): void
    {
        $this->mustBeFinished($customer);

        $files = DB::transaction(function () use ($customer, $by) {
            $leads = Lead::query()->withTrashed()->where('customer_id', $customer->id)->get();
            $trips = $customer->trips()->withTrashed()->with('travellers.documents')->get();
            $name = "Former customer {$customer->id}";
            // Every name that has to go, with what takes its place.
            $names = [$customer->name => $name] + $leads->mapWithKeys(fn (Lead $lead) => [$lead->name => $name])->all();
            foreach ($trips as $trip) {
                foreach ($trip->travellers->values() as $i => $traveller) {
                    $names += [$traveller->name => 'Traveller '.($i + 1)];
                }
            }

            $files = [...$this->chats($customer, $leads), ...$this->calls($customer, $leads), ...$this->travellers($trips)];
            $this->plans($leads, $trips, $names, $name);
            $this->diary($customer, $leads, $trips, $names);
            $this->leads($leads, $names, $name);
            $this->person($customer, $name);
            $this->logs($customer, $leads, $names);
            Activity::log('customer.forgotten', "{$by->name} removed the personal details of {$name}.", $customer);

            return $files;
        });

        // Only after the database agreed, so a failure never leaves half a person.
        Storage::disk(config('travelsetu.private_disk'))->delete(array_values(array_filter($files)));
    }

    /** @return array<int, ?string> files to delete */
    private function chats(Customer $customer, Collection $leads): array
    {
        $chats = Conversation::query()->where('customer_id', $customer->id)->orWhereIn('lead_id', $leads->modelKeys())->get();
        $files = Message::query()->whereIn('conversation_id', $chats->modelKeys())->whereNotNull('attachments')->pluck('attachments')
            ->flatMap(fn ($attachments) => array_column((array) $attachments, 'path'))->all();
        $chats->each->delete();

        return $files;
    }

    /** @return array<int, ?string> */
    private function calls(Customer $customer, Collection $leads): array
    {
        $calls = Call::query()->where('customer_id', $customer->id)->orWhereIn('lead_id', $leads->modelKeys())->get();
        $files = $calls->pluck('recording_path')->all();
        $calls->each->update(['recording_path' => null, 'transcript' => [], 'highlights' => [], 'collected' => [], 'brief' => null, 'promise' => null, 'objection' => null, 'budget_note' => null]);

        return $files;
    }

    /** @return array<int, ?string> */
    private function travellers(Collection $trips): array
    {
        $files = [];
        foreach ($trips as $trip) {
            foreach ($trip->travellers->values() as $i => $traveller) {
                array_push($files, ...$traveller->documents->pluck('path')->all());
                $traveller->documents()->delete();
                $traveller->update(['name' => 'Traveller '.($i + 1), 'ticket_name' => null, 'born_on' => null, 'phone' => null]);
            }
        }

        return $files;
    }

    /** Trips and itineraries keep what was sold, without the people. */
    private function plans(Collection $leads, Collection $trips, array $names, string $name): void
    {
        foreach ($trips as $trip) {
            $trip->update(['requests' => null, 'emergency_contacts' => [], 'itinerary_signed_name' => $trip->itinerary_signed_name ? $name : null, 'title' => strtr($trip->title, $names)]);
            $trip->deliveries()->update(['recipient' => $name, 'message' => null]);
        }
        foreach (ItineraryVersion::query()->whereHas('itinerary', fn ($q) => $q->withTrashed()->whereIn('lead_id', $leads->modelKeys()))->get() as $version) {
            $version->update(['content' => $this->without($version->content, $name), 'approved_by_name' => $version->approved_by_name ? $name : null, 'change_request' => null]);
        }
        foreach (ItineraryTemplate::query()->withTrashed()->whereIn('lead_id', $leads->modelKeys())->get() as $copy) {
            $copy->update(['content' => $this->without($copy->content, $name), 'nickname' => $copy->nickname ? strtr($copy->nickname, $names) : null]);
        }
    }

    private function without(array $content, string $name): array
    {
        if (isset($content['trip'])) {
            $content['trip']['name'] = $name;
        }

        return $content;
    }

    /** Tasks, appointments and team messages often have a name in them. */
    private function diary(Customer $customer, Collection $leads, Collection $trips, array $names): void
    {
        $theirs = fn ($q) => $q->whereIn('lead_id', $leads->modelKeys())->orWhereIn('trip_id', $trips->modelKeys());
        foreach (Task::query()->where($theirs)->get() as $task) {
            $task->update(['title' => strtr($task->title, $names), 'note' => null]);
        }
        foreach (CalendarEvent::query()->where($theirs)->get() as $event) {
            $event->update(['title' => strtr($event->title, $names), 'description' => null]);
        }
        foreach (Appointment::query()->where('customer_id', $customer->id)->orWhereIn('lead_id', $leads->modelKeys())->get() as $appointment) {
            $appointment->update(['title' => strtr($appointment->title, $names), 'note' => null, 'meeting_link' => null]);
        }
        foreach (TeamMessage::query()->whereIn('lead_id', $leads->modelKeys())->get() as $message) {
            $message->update(['body' => strtr($message->body, $names)]);
        }
    }

    private function leads(Collection $leads, array $names, string $name): void
    {
        foreach (LeadTransfer::query()->whereIn('lead_id', $leads->modelKeys())->get() as $transfer) {
            $transfer->update(['reason' => strtr($transfer->reason, $names), 'handover' => []]);
        }
        Referral::query()->whereIn('lead_id', $leads->modelKeys())->update(['name' => $name, 'phone' => null, 'note' => null]);
        foreach ($leads as $lead) {
            // Locked entries protect against changes by the team, not against the person's own right to be forgotten.
            $this->context->system(fn () => $lead->events()->delete());
            $lead->noteList()->delete();
            $lead->update(['name' => $name, 'email' => null, 'phone' => null, 'handle' => null, 'requests' => null, 'notes' => null, 'needs_human_reason' => null, 'ai_suggestion' => null]);
        }
    }

    private function person(Customer $customer, string $name): void
    {
        $customer->noteList()->delete();
        $customer->outreach()->delete();
        Review::query()->where('customer_id', $customer->id)->update(['body' => null, 'reply' => null]);
        $customer->update([
            'name' => $name, 'email' => null, 'phone' => null, 'address' => null, 'city' => null, 'born_on' => null, 'married_on' => null, 'notes' => null, 'labels' => [], 'preferences' => [],
            'marketing_paused_at' => now(), 'marketing_pause_reason' => 'Asked to be removed', 'pan' => $customer->payments()->where('tcs', '>', 0)->exists() ? $customer->pan : null,
        ]);
        $customer->delete();
    }

    /** The log keeps what happened. Another person with the same name keeps theirs. */
    private function logs(Customer $customer, Collection $leads, array $names): void
    {
        $someoneElse = fn (ActivityLog $log) => ($log->subject_type === Lead::class && ! $leads->contains($log->subject_id)) || ($log->subject_type === Customer::class && $log->subject_id !== $customer->id);

        ActivityLog::query()->where(function ($query) use ($names) {
            foreach (array_keys($names) as $was) {
                $query->orWhereLike('description', '%'.addcslashes($was, '%_\\').'%', caseSensitive: true);
            }
        })->get()->reject($someoneElse)->each(fn (ActivityLog $log) => $log->update(['description' => strtr($log->description, $names)]));
    }

    private function mustBeFinished(Customer $customer): void
    {
        if ($customer->trips()->whereNotIn('status', [TripStatus::Completed, TripStatus::Cancelled])->exists()) {
            throw new UserFacing("{$customer->name} still has a trip ahead. Finish or cancel it first.");
        }
        if ($customer->invoices()->where('status', InvoiceStatus::Sent)->exists()) {
            throw new UserFacing("{$customer->name} still has an unpaid invoice. Cancel it or record the payment first.");
        }
    }
}
