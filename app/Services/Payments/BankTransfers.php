<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\PaymentAgreement;
use App\Models\Task;
use App\Services\Leads\LeadTimeline;

/**
 * A traveller says they sent the money by bank transfer. Nobody can know that
 * until a person sees it in the bank, so this only asks the team to look.
 */
class BankTransfers
{
    public function __construct(private readonly LeadTimeline $timeline) {}

    public function tell(Invoice $invoice, PaymentAgreement $agreement, ?string $reference): void
    {
        $amount = agency()->money($agreement->amount, $invoice->currency);
        $lead = $invoice->lead;
        $task = Task::query()->whereNull('done_at')->where('trip_id', $invoice->trip_id)->where('title', "Check the bank for {$invoice->number}")->first()
            ?? new Task(['title' => "Check the bank for {$invoice->number}", 'kind' => 'task', 'trip_id' => $invoice->trip_id, 'lead_id' => $lead?->id, 'assigned_to' => $invoice->trip?->owner_id ?? $lead?->assigned_to ?? agency()->owner_id]);
        $task->fill(['note' => "{$agreement->name} says they sent {$amount}".($reference ? ", reference {$reference}" : '').'. When it is there, record the payment on the Payments page.', 'due_at' => agency()->daytime(now()->toImmutable()->addHours(2))])->save();

        if ($lead !== null) {
            $this->timeline->add($lead, 'money', "Says they paid {$amount} by bank transfer", $reference ? "Reference {$reference}. Not checked yet." : 'Not checked yet.', $agreement, userId: null);
            $lead->update(['needs_human' => true, 'needs_human_reason' => "They say they paid {$invoice->number} by bank transfer. Check the bank account."]);
        }
    }
}
