<?php

namespace App\Http\Middleware;

use App\Enums\Page;
use App\Models\Agency;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\User;
use App\Services\Account\DigitalCard;
use App\Services\Notifications\NotificationCenter;
use App\Services\Team\TeamRoom;
use App\Support\Images;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        // Travellers and visitors get the agency's name and nothing about the people or the plan.
        $isPublic = $request->routeIs('landing', 'public.*', 'invitation.*');

        return [
            ...parent::share($request),
            'app' => ['name' => config('app.name'), 'sandboxTools' => config('travelsetu.sandbox_tools')],
            'auth' => fn () => $isPublic ? null : $this->user($request->user()),
            'agency' => fn () => $isPublic ? $this->host(app(TenantContext::class)->agency()) : $this->agency(app(TenantContext::class)->agency()),
            'counts' => fn () => $isPublic ? null : $this->counts($request->user()),
            // Sent on partial reloads too, so a saved message is never lost.
            'flash' => Inertia::always(fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'data' => $request->session()->get('data'),
            ]),
        ];
    }

    private function user(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        $inAgency = app(TenantContext::class)->id() !== null;

        return $user->brief() + [
            'email' => $user->email,
            'photo' => $user->photoUrl(),
            'role' => $inAgency ? $user->role?->name : null,
            'isOwner' => $inAgency && $user->isOwner(),
            'isPlatformAdmin' => $user->is_platform_admin,
            'rights' => $inAgency ? $user->allRights() : [],
            'preferences' => (object) ($user->preferences ?? []),
        ];
    }

    /** What a page needs to know to write names, money and dates. */
    private function basics(Agency $agency): array
    {
        return [
            'name' => $agency->name,
            'logo' => Images::url($agency->logo_path),
            'currency' => $agency->currency,
            'timezone' => $agency->timezone,
            'today' => $agency->now()->toDateString(),
        ];
    }

    /** The agency on a page for travellers. */
    private function host(?Agency $agency): ?array
    {
        return $agency === null ? null : $this->basics($agency) + [
            'phone' => $agency->support_phone,
            'email' => $agency->support_email,
            'website' => $agency->website,
            'whatsapp' => app(DigitalCard::class)->whatsapp(),
            'badge' => $agency->showsBadge(),
        ];
    }

    private function agency(?Agency $agency): ?array
    {
        if ($agency === null) {
            return null;
        }

        return [
            'id' => $agency->id,
            ...$this->basics($agency),
            'status' => $agency->status,
            'trialDaysLeft' => $agency->status === 'trial' && $agency->trial_ends_at
                ? max(0, (int) ceil(now()->diffInDays($agency->trial_ends_at, false))) : null,
            'plan' => ['code' => $agency->plan->code, 'name' => $agency->plan->name],
            'features' => $agency->isTrying() ? ['*'] : $agency->plan->features,
        ];
    }

    private function counts(?User $user): ?array
    {
        if ($user === null || app(TenantContext::class)->id() === null) {
            return null;
        }

        return [
            'inbox' => $user->accessLevel(Page::Inbox)->value > 0 ? Conversation::query()->where('unread_count', '>', 0)->count() : 0,
            'leads' => $user->accessLevel(Page::Leads)->value > 0 ? Lead::query()->where('status', 'new')->count() : 0,
            'team' => $user->accessLevel(Page::TeamSpace)->value > 0 ? app(TeamRoom::class)->unreadTotal($user) : 0,
            'alerts' => app(NotificationCenter::class)->unreadCount($user),
        ];
    }
}
