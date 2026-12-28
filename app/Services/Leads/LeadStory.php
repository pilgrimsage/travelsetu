<?php

namespace App\Services\Leads;

use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\Payment;
use App\Support\Pdf;
use Illuminate\Support\Carbon;

/**
 * Tells a lead's story in words: the one-minute handover for a colleague, and
 * the record a bank asks for when a traveller disputes a payment.
 */
class LeadStory
{
    public function summary(Lead $lead): string
    {
        $lead->loadMissing(['trip', 'plan']);
        $duration = $lead->nights ? " for {$lead->nights} nights" : '';
        $people = $lead->people() ? "{$lead->people()} ".($lead->people() === 1 ? 'person' : 'people') : 'group size not known';
        $when = $lead->travel_date ? 'travelling on '.$lead->travel_date->format('j M Y') : 'no travel date yet';
        $lines = [($lead->destination ?: 'Destination not known')."{$duration}, {$people}, {$when}."];

        if ($lead->booked_amount) {
            $lines[] = 'Booked at '.agency()->money($lead->booked_amount).'.';
        } elseif ($lead->quoted_amount) {
            $lines[] = 'Quoted '.agency()->money($lead->quoted_amount).($lead->quote_valid_until ? ', valid until '.$lead->quote_valid_until->format('j M') : '').'.';
        }
        if ($lead->requests) {
            $lines[] = 'They asked for: '.rtrim($lead->requests, '.').'.';
        }
        $agreed = $lead->events()->where('is_agreed', true)->latest('happened_at')->first();
        if ($agreed) {
            $lines[] = 'Last agreed: '.rtrim((string) ($agreed->body ?: $agreed->title), '.').'.';
        }
        $promise = $lead->calls()->whereNotNull('promise')->whereNull('promise_kept_at')->latest('started_at')->value('promise');
        if ($promise) {
            $lines[] = 'We promised on a call: '.rtrim($promise, '.').'.';
        }
        foreach ($lead->plan?->rules ?? [] as $rule) {
            $lines[] = match ($rule['kind']) {
                'no' => 'Do not: ', 'prefer' => 'They prefer: ', default => 'Do: '
            }.rtrim($rule['text'], '.').'.';
        }
        if ($lead->plan?->busy_from) {
            $lines[] = 'Do not call between '.Carbon::parse($lead->plan->busy_from)->format('g:i A').' and '.Carbon::parse($lead->plan->busy_to)->format('g:i A').'.';
        }
        $note = $lead->noteList()->latest('is_pinned')->latest()->value('body');
        if ($note) {
            $lines[] = 'Latest note: '.rtrim($note, '.').'.';
        }

        return implode(' ', $lines);
    }

    public function next(Lead $lead): ?string
    {
        $task = $lead->tasks()->pending()->where('kind', '<>', 'personal')->orderByRaw('due_at is null, due_at asc')->first();
        if ($task) {
            return $task->title.($task->due_at ? ', '.$task->due_at->setTimezone(agency()->timezone)->format('j M, g:i A') : '');
        }
        if ($lead->next_action) {
            return $lead->next_action.($lead->next_follow_up_at ? ', '.$lead->next_follow_up_at->setTimezone(agency()->timezone)->format('j M, g:i A') : '');
        }

        return app(LeadIntake::class)->suggestion($lead);
    }

    /** PDF bytes of the record of what was agreed, sent and paid. */
    public function proof(Lead $lead): string
    {
        $events = $lead->events()->orderBy('happened_at')->orderBy('id')->get();

        return Pdf::render('pdf.proof', [
            'lead' => $lead,
            'agreed' => $events->filter(fn (LeadEvent $event) => $event->is_agreed),
            'events' => $events->reject(fn (LeadEvent $event) => $event->kind === 'step'),
            'payments' => Payment::query()->with('invoice')->whereIn('invoice_id', $lead->invoices()->select('id'))->orderBy('paid_at')->get(),
        ]);
    }
}
