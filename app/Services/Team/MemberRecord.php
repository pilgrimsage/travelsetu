<?php

namespace App\Services\Team;

use App\Enums\LeadStatus;
use App\Models\ActivityLog;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Trip;
use App\Models\User;
use App\Support\Money;
use App\Support\Sql;

/**
 * One team member: what they may do, how their leads are going and, for the
 * owner, what they did.
 */
class MemberRecord
{
    public function row(User $member): array
    {
        return $member->brief() + [
            'email' => $member->email, 'phone' => $member->phone, 'photo' => $member->photoUrl(), 'speciality' => $member->speciality, 'language' => $member->language,
            'role' => ['id' => $member->role_id, 'name' => $member->role?->name, 'key' => $member->role?->key], 'is_owner' => $member->isOwner(),
            'rights' => $member->allRights(), 'own_rights' => $member->rights !== null && ! $member->isOwner(),
            'is_active' => $member->is_active, 'takes_leads' => $member->takes_leads, 'last_seen_at' => $member->last_seen_at, 'joined_at' => $member->created_at,
        ];
    }

    public function numbers(User $member): array
    {
        $leads = Lead::query()->where('assigned_to', $member->id)->toBase()->selectRaw('
            count(*) as handled,
            count(case when status = ? then 1 end) as won,
            count(case when status not in (?, ?, ?) then 1 end) as open,
            '.Sql::replyMinutes().' as reply_minutes
        ', [LeadStatus::Won->value, LeadStatus::Won->value, LeadStatus::Lost->value, LeadStatus::Dormant->value])->first();
        $trips = Trip::query()->where('owner_id', $member->id)->where('status', '<>', 'cancelled')->pluck('total');

        return [
            'handled' => (int) $leads->handled, 'open' => (int) $leads->open, 'won' => (int) $leads->won, 'win_rate' => $leads->handled ? (int) round($leads->won / $leads->handled * 100) : null,
            'messages' => Message::query()->where('user_id', $member->id)->where('direction', 'out')->where('status', '<>', 'draft')->count(),
            'reply_minutes' => $leads->reply_minutes === null ? null : (int) round($leads->reply_minutes),
            'bookings' => $trips->count(), 'booked' => Money::sum($trips),
        ];
    }

    public function openLeads(User $member): array
    {
        return Lead::query()->open()->where('assigned_to', $member->id)->orderByRaw('next_follow_up_at is null, next_follow_up_at asc')->limit(50)->get()
            ->map(fn (Lead $lead) => ['id' => $lead->id, 'name' => $lead->name, 'destination' => $lead->destination, 'status' => $lead->status->value, 'next' => $lead->ai_suggestion, 'value' => $lead->value()])->all();
    }

    public function activity(User $member): array
    {
        return ActivityLog::query()->where('user_id', $member->id)->latest('id')->limit(80)->get()
            ->map(fn (ActivityLog $log) => ['id' => $log->id, 'action' => $log->action, 'text' => $log->description, 'at' => $log->created_at])->all();
    }
}
