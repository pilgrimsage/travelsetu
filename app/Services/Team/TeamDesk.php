<?php

namespace App\Services\Team;

use App\Enums\Page;
use App\Exceptions\UserFacing;
use App\Mail\TeamInvitationMail;
use App\Models\Invitation;
use App\Models\Lead;
use App\Models\Role;
use App\Models\User;
use App\Services\Activity;
use App\Services\Leads\LeadDesk;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Who works at the agency and what they may do.
 *
 * Two rules hold everywhere: nobody can give away rights they don't have, and
 * an agency always keeps one active owner.
 */
class TeamDesk
{
    private const INVITATION_DAYS = 7;

    public function __construct(private readonly LeadDesk $leads, private readonly TenantContext $context) {}

    /** Free seats in the plan. An open invitation holds one. null means no limit. */
    public function seatsLeft(): ?int
    {
        $limit = agency()->limit('team_members');

        return $limit === null ? null : max(0, $limit - User::query()->where('is_active', true)->count() - $this->openInvitations()->count());
    }

    public function openInvitations()
    {
        return Invitation::query()->whereNull('accepted_at')->where('expires_at', '>', now());
    }

    /**
     * @param  array{name: string, email: string, role_id: int, rights?: ?array<string, int>}  $data
     * @return string the link to accept, which is shown once and never stored
     */
    public function invite(array $data, User $by): string
    {
        $role = Role::query()->findOrFail($data['role_id']);
        $this->mustBeAllowed($by, $role, $data['rights'] ?? null);

        // One person signs in to one agency, and an email address signs in once.
        if ($this->context->system(fn () => User::query()->where('email', $data['email'])->exists())) {
            throw new UserFacing('Someone already signs in to TravelSetu with this email address. Use another one.');
        }
        Invitation::query()->whereNull('accepted_at')->where('email', $data['email'])->delete();
        $this->mustHaveSeat();

        [$token, $hash] = $this->token();
        $invitation = Invitation::query()->create([
            'name' => $data['name'], 'email' => $data['email'], 'role_id' => $role->id, 'rights' => $role->isOwner() ? null : ($data['rights'] ?? null),
            'invited_by' => $by->id, 'token_hash' => $hash, 'expires_at' => now()->addDays(self::INVITATION_DAYS),
        ]);
        Activity::log('team.invited', "{$by->name} invited {$data['name']} as {$role->name}.", $invitation);

        return $this->mail($invitation->setRelation('role', $role), $token, $by);
    }

    /** A new link. The old one stops working. */
    public function resend(Invitation $invitation, User $by): string
    {
        [$token, $hash] = $this->token();
        $invitation->update(['token_hash' => $hash, 'expires_at' => now()->addDays(self::INVITATION_DAYS), 'invited_by' => $by->id]);

        return $this->mail($invitation->loadMissing('role'), $token, $by);
    }

    /** Looks across agencies, because the visitor has not signed in yet. */
    public function find(string $token): ?Invitation
    {
        $invitation = $this->context->system(fn () => Invitation::query()->with(['role', 'agency'])->where('token_hash', hash('sha256', $token))->first());

        return $invitation?->isOpen() ? $invitation : null;
    }

    /** @param array{name: string, password: string, phone?: ?string} $data */
    public function accept(Invitation $invitation, array $data): User
    {
        return $this->context->run($invitation->agency_id, fn () => DB::transaction(function () use ($invitation, $data) {
            // Two clicks on the button must not make two people.
            $open = Invitation::query()->lockForUpdate()->find($invitation->id);
            if (! $open?->isOpen()) {
                throw new UserFacing('This invitation was already used. Sign in instead.');
            }
            $user = User::query()->make([
                'name' => $data['name'], 'email' => $open->email, 'phone' => $data['phone'] ?? null, 'password' => $data['password'], 'role_id' => $open->role_id, 'rights' => $open->rights,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $open->update(['accepted_at' => now()]);
            Activity::log('team.joined', "{$user->name} joined the team.", $user);

            return $user;
        }));
    }

    /** @param array{role_id?: int, rights?: ?array<string, int>, takes_leads?: bool, name?: string, phone?: ?string, speciality?: ?string} $data */
    public function update(User $member, array $data, User $by): void
    {
        $role = Role::query()->findOrFail($data['role_id'] ?? $member->role_id);
        $this->mustManage($by, $member);
        if ($role->id !== $member->role_id || array_key_exists('rights', $data)) {
            $this->mustBeAllowed($by, $role, $data['rights'] ?? null);
        }
        if ($member->isOwner() && ! $role->isOwner()) {
            $this->mustKeepAnOwner($member);
        }

        $member->fill($data);
        if ($role->isOwner()) {
            $member->rights = null;
        }
        $changed = $member->isDirty(['role_id', 'rights']);
        $member->save();
        $changed && Activity::log('team.rights', "{$by->name} changed what {$member->name} may do ({$role->name}).", $member);
    }

    /** The person can't sign in any more. Their work stays, their open leads can move on. */
    public function remove(User $member, ?User $heir, User $by): int
    {
        if ($member->is($by)) {
            throw new UserFacing('You can\'t remove yourself.');
        }
        $this->mustManage($by, $member);
        if ($member->isOwner()) {
            $this->mustKeepAnOwner($member);
        }

        $moved = 0;
        if ($heir !== null) {
            Lead::query()->open()->where('assigned_to', $member->id)->get()->each(function (Lead $lead) use ($heir, $member, &$moved) {
                $this->leads->transfer($lead, $heir, "{$member->name} left the team");
                $moved++;
            });
        }
        $member->update(['is_active' => false]);
        $member->signOutEverywhere();
        if (agency()->owner_id === $member->id) {
            agency()->update(['owner_id' => $this->owners()->where('id', '<>', $member->id)->value('id')]);
        }
        Activity::log('team.removed', "{$by->name} removed {$member->name} from the team.", $member);

        return $moved;
    }

    public function bringBack(User $member, User $by): void
    {
        $this->mustManage($by, $member);
        $this->mustHaveSeat();
        $member->update(['is_active' => true]);
        Activity::log('team.back', "{$by->name} brought {$member->name} back.", $member);
    }

    /** @param array{name: string, rights: array<string, int>} $data */
    public function saveRole(?Role $role, array $data, User $by): Role
    {
        if ($role?->isOwner()) {
            throw new UserFacing('The owner can always do everything.');
        }
        $this->mustBeWithin($by, $data['rights']);

        $role ??= new Role(['key' => Str::limit(Str::slug($data['name'], '_') ?: 'role', 32, '').'_'.Str::lower(Str::random(5)), 'sort' => 100]);
        $role->fill(['name' => $data['name'], 'rights' => $data['rights']])->save();
        Activity::log('team.role', "{$by->name} saved the role {$role->name}.", $role);

        return $role;
    }

    public function removeRole(Role $role): void
    {
        if ($role->is_system) {
            throw new UserFacing('This role comes with TravelSetu and stays. You can change its rights.');
        }
        if ($role->users()->exists() || $this->openInvitations()->where('role_id', $role->id)->exists()) {
            throw new UserFacing('Someone still has this role. Give them another one first.');
        }
        $role->delete();
    }

    private function mustHaveSeat(): void
    {
        if ($this->seatsLeft() === 0) {
            throw new UserFacing((agency()->isTrying() ? 'The free trial' : agency()->plan->name).' allows '.agency()->limit('team_members').' team members. '.(agency()->status === 'trial' ? 'Choose a plan' : 'Move to a bigger plan').' to add more.');
        }
    }

    /** Only an owner may change another owner. */
    private function mustManage(User $by, User $member): void
    {
        if ($member->isOwner() && ! $by->isOwner()) {
            throw new UserFacing('Only an owner can change an owner.');
        }
    }

    private function mustBeAllowed(User $by, Role $role, ?array $rights): void
    {
        if ($by->isOwner()) {
            return;
        }
        if ($role->isOwner()) {
            throw new UserFacing('Only an owner can add another owner.');
        }
        $this->mustBeWithin($by, $rights ?? $role->allRights());
    }

    private function mustBeWithin(User $by, array $rights): void
    {
        foreach ($rights as $page => $level) {
            if (! $by->canOpen($page, (int) $level)) {
                throw new UserFacing('You can\'t give more rights than you have yourself. Check '.Page::from($page)->label().'.');
            }
        }
    }

    private function mustKeepAnOwner(User $member): void
    {
        if ($this->owners()->where('id', '<>', $member->id)->doesntExist()) {
            throw new UserFacing('An agency needs one owner. Make someone else an owner first.');
        }
    }

    private function owners()
    {
        return User::query()->where('is_active', true)->whereHas('role', fn ($q) => $q->where('key', 'owner'));
    }

    /** @return array{0: string, 1: string} */
    private function token(): array
    {
        $token = Str::random(48);

        return [$token, hash('sha256', $token)];
    }

    private function mail(Invitation $invitation, string $token, User $by): string
    {
        $link = route('invitation.show', $token);
        try {
            Mail::to($invitation->email, $invitation->name)->send(new TeamInvitationMail($by->name, agency()->name, $invitation->role->name, $link));
        } catch (Throwable $e) {
            // The person who invites gets the link too, so mail trouble doesn't stop them.
            report($e);
        }

        return $link;
    }
}
