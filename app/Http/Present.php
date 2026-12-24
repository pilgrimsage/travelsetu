<?php

namespace App\Http;

use App\Models\Appointment;
use App\Models\Automation;
use App\Models\Call;
use App\Models\Conversation;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\ItineraryVersion;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\Message;
use App\Models\Note;
use App\Models\Payment;
use App\Models\Review;
use App\Models\Task;
use App\Models\TravellerDocument;
use App\Models\Trip;
use App\Models\TripFile;
use App\Models\TripItem;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * Turns records into the small arrays the screens use, so a message, a call or
 * an invoice has the same shape on every page. Load the relations first.
 */
final class Present
{
    public static function person(?User $user): ?array
    {
        return $user ? ['id' => $user->id, 'name' => $user->name, 'photo' => $user->photo_path ? Storage::disk('public')->url($user->photo_path) : null] : null;
    }

    /** Needs: user. */
    public static function message(Message $message): array
    {
        return [
            'id' => $message->id, 'conversation_id' => $message->conversation_id, 'direction' => $message->direction, 'author' => $message->author,
            'by' => match ($message->author) {
                'ai' => 'AI', 'system' => 'Automatic', 'user' => $message->user?->name ?? 'Team', default => null
            },
            'type' => $message->type, 'subject' => $message->subject, 'body' => $message->body, 'whole' => $message->meta['whole'] ?? null, 'status' => $message->status, 'error' => $message->error,
            'at' => $message->sent_at ?? $message->created_at, 'template' => $message->meta['template']['name'] ?? null,
            'files' => array_values(array_map(fn (array $file, int $i) => [
                'name' => $file['name'] ?? 'File', 'mime' => $file['mime'] ?? null, 'url' => $file['url'] ?? (isset($file['path']) ? route('inbox.file', [$message->id, $i]) : null),
                'index' => $i, 'waiting' => isset($file['source']), 'problem' => $file['problem'] ?? null,
            ], $message->attachments, array_keys($message->attachments))),
        ];
    }

    public static function conversation(Conversation $conversation): array
    {
        return [
            'id' => $conversation->id, 'kind' => $conversation->kind, 'channel' => $conversation->channel->value, 'name' => $conversation->contact_name, 'address' => $conversation->external_id,
            'ai_mode' => $conversation->ai_mode, 'unread' => $conversation->unread_count, 'starred' => $conversation->is_starred, 'needs_human' => $conversation->needs_human,
            'needs_human_reason' => $conversation->needs_human_reason, 'preview' => $conversation->last_message_preview, 'at' => $conversation->last_message_at,
            'can_write_freely' => $conversation->isWithinReplyWindow(),
        ];
    }

    /** Needs: user. */
    public static function call(Call $call): array
    {
        return [
            'id' => $call->id, 'ref' => $call->ref, 'by' => $call->by, 'agent' => $call->by === 'ai' ? 'AI agent' : ($call->user?->name ?? 'Team'), 'stage' => $call->stage, 'status' => $call->status,
            'scheduled_for' => $call->scheduled_for, 'started_at' => $call->started_at, 'at' => $call->started_at ?? $call->scheduled_for, 'seconds' => $call->duration_seconds,
            'outcome' => $call->outcome, 'interest' => $call->interest, 'next_step' => $call->next_step, 'next_step_at' => $call->next_step_at, 'brief' => $call->brief,
            'promise' => $call->promise, 'promise_kept_at' => $call->promise_kept_at,
        ];
    }

    /** Needs: assignee, lead, trip. */
    public static function task(Task $task): array
    {
        return [
            'id' => $task->id, 'title' => $task->title, 'note' => $task->note, 'kind' => $task->kind, 'due_at' => $task->due_at, 'done_at' => $task->done_at,
            'is_late' => $task->done_at === null && (bool) $task->due_at?->isPast(), 'assignee' => self::person($task->assignee),
            'lead' => $task->lead?->only(['id', 'name']), 'trip' => $task->trip?->only(['id', 'ref', 'title']),
        ];
    }

    /** Needs: lead, customer, host. */
    public static function appointment(Appointment $appointment): array
    {
        return [
            'id' => $appointment->id, 'title' => $appointment->title, 'kind' => $appointment->kind, 'kind_label' => $appointment->kindLabel(), 'starts_at' => $appointment->starts_at, 'ends_at' => $appointment->ends_at,
            'status' => $appointment->status, 'by_ai' => $appointment->by_ai, 'link' => $appointment->meeting_link, 'note' => $appointment->note, 'host' => self::person($appointment->host),
            'with' => $appointment->lead?->name ?? $appointment->customer?->name, 'lead_id' => $appointment->lead_id, 'page' => route('public.appointment', $appointment->token),
        ];
    }

    /** Needs: itinerary. */
    public static function version(ItineraryVersion $version): array
    {
        return [
            'id' => $version->id, 'number' => $version->number, 'ref' => $version->itinerary->ref, 'title' => $version->itinerary->title, 'destination' => $version->itinerary->destination, 'nights' => $version->itinerary->nights,
            'itinerary_id' => $version->itinerary_id, 'lead_id' => $version->itinerary->lead_id, 'status' => $version->status, 'total' => $version->total, 'per_person' => $version->price_per_person, 'currency' => $version->currency,
            'valid_until' => $version->valid_until?->toDateString(), 'is_expired' => $version->isExpired(), 'sent_at' => $version->sent_at, 'sent_via' => $version->sent_via, 'viewed_at' => $version->viewed_at, 'views' => $version->views,
            'approved_at' => $version->approved_at, 'approved_by' => $version->approved_by_name, 'change_request' => $version->change_request, 'created_at' => $version->created_at, 'updated_at' => $version->updated_at,
            'page' => route('public.itinerary', $version->token),
        ];
    }

    public static function invoice(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id, 'number' => $invoice->number, 'trip_id' => $invoice->trip_id, 'kind' => $invoice->kind, 'title' => $invoice->title, 'amount' => $invoice->amount, 'currency' => $invoice->currency,
            'price' => $invoice->price(), 'tcs' => $invoice->tcs, 'tcs_percent' => $invoice->tcs_percent,
            'status' => $invoice->displayStatus(), 'due_on' => $invoice->due_on?->toDateString(), 'sent_at' => $invoice->sent_at, 'paid_at' => $invoice->paid_at, 'note' => $invoice->note,
            'reminders' => $invoice->reminders, 'page' => route('public.pay', $invoice->token),
        ];
    }

    /** Needs: invoice, recorder. */
    public static function payment(Payment $payment): array
    {
        return [
            'id' => $payment->id, 'invoice' => $payment->invoice->number, 'kind' => $payment->invoice->kind, 'amount' => $payment->amount, 'tcs' => $payment->tcs, 'currency' => $payment->currency, 'method' => $payment->method,
            'gateway' => $payment->gateway, 'reference' => $payment->reference ?? $payment->gateway_payment_id, 'note' => $payment->note, 'paid_at' => $payment->paid_at, 'recorded_by' => $payment->recorder?->name,
            'agreement_id' => $payment->agreement_id,
        ];
    }

    public static function trip(Trip $trip): array
    {
        return [
            'id' => $trip->id, 'ref' => $trip->ref, 'title' => $trip->title, 'destination' => $trip->destination, 'starts_on' => $trip->starts_on->toDateString(), 'ends_on' => $trip->ends_on->toDateString(),
            'nights' => $trip->nights(), 'adults' => $trip->adults, 'children' => $trip->children, 'people' => $trip->people(), 'total' => $trip->total, 'currency' => $trip->currency, 'status' => $trip->status->value,
            'group_type' => $trip->group_type, 'lead_id' => $trip->lead_id, 'customer_id' => $trip->customer_id,
        ];
    }

    /** Needs: files. */
    public static function item(TripItem $item, bool $withCost): array
    {
        return [
            'id' => $item->id, 'kind' => $item->kind->value, 'name' => $item->name, 'vendor' => $item->vendor, 'vendor_phone' => $item->vendor_phone, 'vendor_email' => $item->vendor_email,
            'reference' => $item->reference, 'status' => $item->status, 'details' => (object) $item->details, 'note' => $item->note, 'on' => $item->happensOn()?->toDateString(),
            'requested_at' => $item->requested_at, 'confirmed_at' => $item->confirmed_at, 'files' => $item->files->map(self::file(...))->all(),
        ] + ($withCost ? ['cost' => $item->cost, 'sell' => $item->sell] : []);
    }

    public static function file(TripFile $file): array
    {
        return [
            'id' => $file->id, 'name' => $file->name, 'category' => $file->category, 'mime' => $file->mime, 'size' => $file->size, 'for_traveller' => $file->for_traveller, 'at' => $file->created_at,
            'item_id' => $file->trip_item_id, 'url' => route('bookings.files.show', [$file->trip_id, $file->id]),
        ];
    }

    /** Needs: verifier. The full number never leaves the server. */
    public static function paper(TravellerDocument $document): array
    {
        return [
            'id' => $document->id, 'type' => $document->type->value, 'label' => $document->type->label(), 'status' => $document->status, 'number' => $document->number_last4 ? "•••• {$document->number_last4}" : null,
            'name' => $document->name_on_document, 'expires_on' => $document->expires_on?->toDateString(), 'file' => $document->file_name, 'mime' => $document->mime, 'size' => $document->size, 'note' => $document->note,
            'from_traveller' => $document->from_traveller, 'verified_by' => $document->verifier?->name, 'verified_at' => $document->verified_at, 'updated_at' => $document->updated_at,
        ];
    }

    /** Needs: sender. */
    public static function delivery(Delivery $delivery): array
    {
        return [
            'id' => $delivery->id, 'kind' => $delivery->kind, 'audience' => $delivery->audience, 'recipient' => $delivery->recipient, 'channel' => $delivery->channel, 'items' => $delivery->items,
            'message' => $delivery->message, 'by' => $delivery->sender?->name, 'at' => $delivery->created_at,
        ];
    }

    /** Needs: user, locker. */
    public static function event(LeadEvent $event): array
    {
        return [
            'id' => $event->id, 'kind' => $event->kind, 'title' => $event->title, 'body' => $event->body, 'by' => $event->user?->name, 'at' => $event->happened_at, 'agreed' => $event->is_agreed,
            'locked_at' => $event->locked_at, 'locked_by' => $event->locker?->name,
        ];
    }

    /** Needs: user. */
    public static function note(Note $note): array
    {
        return ['id' => $note->id, 'body' => $note->body, 'pinned' => $note->is_pinned, 'by' => self::person($note->user), 'at' => $note->created_at];
    }

    public static function review(Review $review): array
    {
        return [
            'id' => $review->id, 'rating' => $review->rating, 'body' => $review->body, 'would_recommend' => $review->would_recommend, 'is_private' => $review->is_private, 'source' => $review->source,
            'reply' => $review->reply, 'reply_status' => $review->reply_status, 'replied_at' => $review->replied_at, 'requested_at' => $review->requested_at, 'submitted_at' => $review->submitted_at,
            'page' => route('public.review', $review->token),
        ];
    }

    public static function automation(Automation $automation): array
    {
        return [
            'id' => $automation->id, 'key' => $automation->key, 'group' => $automation->group, 'when' => $automation->words('when'), 'then' => $automation->words('then'), 'enabled' => $automation->enabled, 'in_plan' => $automation->isInPlan(),
            'config' => (object) $automation->config, 'runs' => $automation->runs, 'last_run_at' => $automation->last_run_at,
        ];
    }

    public static function leadBrief(Lead $lead): array
    {
        return [
            'id' => $lead->id, 'ref' => $lead->ref, 'name' => $lead->name, 'phone' => $lead->phone, 'email' => $lead->email, 'channel' => $lead->channel->value, 'destination' => $lead->destination, 'nights' => $lead->nights,
            'travel_date' => $lead->travel_date?->toDateString(), 'people' => $lead->people(), 'status' => $lead->status->value, 'value' => $lead->value(), 'labels' => $lead->labels,
        ];
    }
}
