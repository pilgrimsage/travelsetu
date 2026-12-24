<?php

namespace App\Services\Notifications;

use App\Mail\NoticeMail;
use App\Models\Campaign;
use App\Models\Lead;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Tells people something they should know now, also when TravelSetu is not
 * open. What the bell shows is worked out by NotificationCenter.
 */
class Notices
{
    public function owner(string $title, string $text, string $link, string $button): void
    {
        $this->email(agency()->owner, $title, $text, $link, $button);
    }

    /** Someone who has left can't do anything about it, so then the owner hears it. */
    public function tell(?User $person, string $title, string $text, string $link, string $button): void
    {
        $this->email($person?->is_active ? $person : agency()->owner, $title, $text, $link, $button);
    }

    /** Something a rule wants a person to do: on their list for today, on their bell and in their mailbox. */
    public function ask(User $person, string $title, string $text, Lead|Campaign $about): void
    {
        Task::query()->create(['kind' => 'rule', 'title' => Str::limit($title, 480), 'note' => $text, 'assigned_to' => $person->id, 'due_at' => now(), $about instanceof Lead ? 'lead_id' : 'campaign_id' => $about->id]);
        $this->email($person, $title, $text, $about instanceof Lead ? route('leads.show', $about) : route('marketing.show', $about), $about instanceof Lead ? 'Open the lead' : 'Open the campaign');
    }

    private function email(?User $person, string $title, string $text, string $link, string $button): void
    {
        // An address that nobody confirmed may be somebody else's.
        if ($person?->is_active && $person->hasVerifiedEmail()) {
            Mail::to($person->email, $person->name)->queue(new NoticeMail($title, $text, $link, $button));
        }
    }
}
