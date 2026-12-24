<?php

namespace App\Models;

use App\Enums\AccessLevel;
use App\Enums\Page;
use App\Models\Concerns\BelongsToAgency;
use App\Models\Concerns\FoundByNumber;
use App\Models\Concerns\KeepsTimeInUtc;
use App\Services\Activity;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * Someone who signs in. Team members belong to one agency. Platform admins
 * have no agency.
 *
 * The users table has no row-level security because sign-in looks people up
 * by email before an agency is known. BelongsToAgency still limits every
 * query to the current agency once one is set.
 */
class User extends Authenticatable implements MustVerifyEmail
{
    use BelongsToAgency, FoundByNumber, KeepsTimeInUtc, Notifiable, TwoFactorAuthenticatable;

    protected $guarded = ['id', 'agency_id', 'is_platform_admin'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected $attributes = ['is_active' => true, 'takes_leads' => true, 'is_platform_admin' => false, 'preferences' => '{}'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime', 'password' => 'hashed', 'two_factor_confirmed_at' => 'datetime',
            'is_platform_admin' => 'boolean', 'is_active' => 'boolean', 'takes_leads' => 'boolean',
            'last_lead_at' => 'datetime', 'last_seen_at' => 'datetime', 'rights' => 'array', 'preferences' => 'array',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::set(fn (string $email) => mb_strtolower(trim($email)));
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function isOwner(): bool
    {
        return (bool) $this->role?->isOwner();
    }

    /** A person follows the role, unless the owner gave them rights of their own. */
    public function accessLevel(Page|string $page): AccessLevel
    {
        if ($this->role === null) {
            return AccessLevel::None;
        }
        if ($this->rights === null || $this->isOwner()) {
            return $this->role->level($page);
        }

        return AccessLevel::tryFrom((int) ($this->rights[$page instanceof Page ? $page->value : $page] ?? 0)) ?? AccessLevel::None;
    }

    /** @return array<string, int> */
    public function allRights(): array
    {
        return collect(Page::cases())->mapWithKeys(fn (Page $page) => [$page->value => $this->accessLevel($page)->value])->all();
    }

    /** 1 may look, 2 may make, 3 may check. */
    public function canOpen(Page|string $page, int $level = 1): bool
    {
        return $this->accessLevel($page)->value >= $level;
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];

        return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1).(count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
    }

    /** @return array{on: bool, started: bool} */
    public function twoFactorState(): array
    {
        return ['on' => $this->two_factor_confirmed_at !== null, 'started' => $this->two_factor_secret !== null && $this->two_factor_confirmed_at === null];
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }

    /** An install without a mail server can do without the confirming link. */
    public function hasVerifiedEmail(): bool
    {
        return $this->email_verified_at !== null || ! config('travelsetu.verify_email');
    }

    /** A new address counts once someone has opened the link we send there. */
    public function changeEmail(string $email): void
    {
        $this->forceFill(['email' => $email, 'email_verified_at' => null])->save();
        Activity::log('profile.email', "{$this->name} changed their email address.", $this);

        if (! $this->hasVerifiedEmail()) {
            $this->sendEmailVerificationNotification();
        }
    }

    /** End every session of this person, or every one except this browser's. */
    public function signOutEverywhere(?string $exceptSession = null): void
    {
        DB::table(config('session.table'))->where('user_id', $this->id)->when($exceptSession, fn ($q) => $q->where('id', '<>', $exceptSession))->delete();
        // A new token also ends "keep me signed in" on the other devices.
        $this->forceFill(['remember_token' => Str::random(60)])->save();
    }

    /** What other people's screens need to draw this person. */
    public function brief(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'initials' => $this->initials()];
    }
}
