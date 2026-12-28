<?php

namespace App\Services\Leads;

use App\Enums\Page;
use App\Models\Message;
use App\Models\User;

/**
 * Picks who gets the next lead, the way the agency set it up: in turn, always
 * the same person, or whoever answered a traveller last.
 */
class LeadRouter
{
    public function next(): ?User
    {
        $team = User::query()->with('role')->where('is_active', true)->where('takes_leads', true)->orderByRaw('last_lead_at is not null, last_lead_at asc')->orderBy('id')->get()
            ->filter(fn (User $user) => $user->canOpen(Page::Leads, 2));

        $user = match (agency()->setting('leads.routing')) {
            'person' => $team->firstWhere('id', agency()->setting('leads.routing_user_id')),
            'last_replied' => $team->firstWhere('id', Message::query()->whereIn('user_id', $team->modelKeys())->where('direction', 'out')->latest('id')->value('user_id')),
            default => null,
        } ?? $team->first();

        $user?->forceFill(['last_lead_at' => now()])->save();

        return $user ?? agency()->owner;
    }
}
