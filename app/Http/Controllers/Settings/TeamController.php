<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AccessLevel;
use App\Enums\Page;
use App\Http\Controllers\Controller;
use App\Models\Invitation;
use App\Models\Role;
use App\Models\User;
use App\Services\Team\MemberRecord;
use App\Services\Team\TeamDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    public function __construct(private readonly TeamDesk $desk) {}

    public function show(Request $request, User $user, MemberRecord $record): Response
    {
        return Inertia::render('settings/Member', [
            'member' => $record->row($user->loadMissing('role')) + ['is_me' => $user->is($request->user())],
            'numbers' => fn () => $record->numbers($user),
            'open_leads' => fn () => $record->openLeads($user),
            // What someone did all day is for the owner's eyes only.
            'activity' => fn () => $request->user()->isOwner() ? $record->activity($user) : null,
            'roles' => fn () => Role::query()->orderBy('sort')->orderBy('id')->get()->map(fn (Role $role) => ['id' => $role->id, 'key' => $role->key, 'name' => $role->name, 'rights' => $role->allRights(), 'is_owner' => $role->isOwner()]),
            'pages' => Page::options(),
            'levels' => array_map(fn (AccessLevel $level) => ['value' => $level->value, 'label' => $level->label()], AccessLevel::cases()),
            'colleagues' => fn () => User::query()->with('role')->where('is_active', true)->whereKeyNot($user->id)->orderBy('name')->get()->filter(fn (User $u) => $u->canOpen(Page::Leads, 2))->map->brief()->values(),
        ]);
    }

    public function invite(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:255'],
            'role_id' => ['required', Rule::exists('roles', 'id')], ...$this->rightsRules('nullable'),
        ], ['name.required' => 'Type a name.', 'email.required' => 'Type an email address.', 'role_id.required' => 'Pick a role.']);
        $data['email'] = mb_strtolower(trim($data['email']));

        return $this->done("Invitation sent to {$data['name']}.", ['link' => $this->desk->invite($data, $request->user())]);
    }

    public function resend(Request $request, Invitation $invitation): RedirectResponse
    {
        abort_if($invitation->accepted_at !== null, 404);

        return $this->done('Sent again. The old link no longer works.', ['link' => $this->desk->resend($invitation, $request->user())]);
    }

    public function revoke(Invitation $invitation): RedirectResponse
    {
        abort_if($invitation->accepted_at !== null, 404);
        $invitation->delete();

        return $this->done('Invitation taken back.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'], 'phone' => ['sometimes', 'nullable', 'string', 'max:32'], 'speciality' => ['sometimes', 'nullable', 'string', 'max:160'],
            'takes_leads' => ['sometimes', 'boolean'], 'role_id' => ['sometimes', 'required', Rule::exists('roles', 'id')], ...$this->rightsRules('sometimes', 'nullable'),
        ]);
        $this->desk->update($user, $data, $request->user());

        return $this->done('Saved.');
    }

    public function remove(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['heir' => ['nullable', Rule::exists('users', 'id')->where('agency_id', agency()->id)->where('is_active', true)->whereNot('id', $user->id)]]);
        $moved = $this->desk->remove($user, isset($data['heir']) ? User::query()->find($data['heir']) : null, $request->user());

        return redirect()->route('settings.show', 'team', 303)->with('success', "{$user->name} can't sign in any more.".($moved ? ' '.trans_choice('{1} :count open lead moved.|[2,*] :count open leads moved.', $moved) : ''));
    }

    public function restore(Request $request, User $user): RedirectResponse
    {
        $this->desk->bringBack($user, $request->user());

        return $this->done("{$user->name} is back in the team.");
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $role = $this->desk->saveRole(null, $this->roleData($request), $request->user());

        return $this->done("The role {$role->name} is ready.");
    }

    public function updateRole(Request $request, Role $role): RedirectResponse
    {
        $this->desk->saveRole($role, $this->roleData($request, $role), $request->user());

        return $this->done('Saved. Everyone with this role gets the new rights at once.');
    }

    public function destroyRole(Role $role): RedirectResponse
    {
        $this->desk->removeRole($role);

        return $this->done('Role removed.');
    }

    private function roleData(Request $request, ?Role $role = null): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:60', Rule::unique('roles', 'name')->ignore($role?->id)], ...$this->rightsRules('required')], ['name.required' => 'Name the role.', 'name.unique' => 'There is already a role with this name.']);
    }

    private function rightsRules(string ...$presence): array
    {
        $pages = array_column(Page::cases(), 'value');

        return ['rights' => [...$presence, 'array:'.implode(',', $pages), 'size:'.count($pages)], 'rights.*' => ['integer', 'between:0,3']];
    }
}
