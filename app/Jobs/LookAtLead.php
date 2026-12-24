<?php

namespace App\Jobs;

use App\Models\Lead;
use App\Services\Automation\LeadRules;
use App\Services\Automation\OwnRules;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** Checks the agency's own rules after something about a lead has changed. */
#[Tries(2)]
#[Timeout(60)]
class LookAtLead implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly int $leadId, private readonly ?string $said)
    {
        $this->onQueue('messages');
    }

    /** Most agencies have no rule of their own, and then there is nothing to do. */
    public static function after(Lead $lead, ?string $said = null): void
    {
        OwnRules::active('lead')->isNotEmpty() && self::dispatch($lead->id, $said === null ? null : mb_substr($said, 0, 4000))->afterCommit();
    }

    public function handle(LeadRules $rules): void
    {
        $lead = Lead::query()->find($this->leadId);
        $lead && $rules->look($lead, $this->said);
    }
}
