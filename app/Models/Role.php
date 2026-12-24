<?php

namespace App\Models;

use App\Enums\AccessLevel;
use App\Enums\Page;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends TenantModel
{
    protected $attributes = ['rights' => '{}', 'is_system' => false];

    protected function casts(): array
    {
        return ['rights' => 'array', 'is_system' => 'boolean'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isOwner(): bool
    {
        return $this->key === 'owner';
    }

    public function level(Page|string $page): AccessLevel
    {
        if ($this->isOwner()) {
            return AccessLevel::Checker;
        }

        $key = $page instanceof Page ? $page->value : $page;

        return AccessLevel::tryFrom((int) ($this->rights[$key] ?? 0)) ?? AccessLevel::None;
    }

    /** @return array<string, int> */
    public function allRights(): array
    {
        $rights = [];
        foreach (Page::cases() as $page) {
            $rights[$page->value] = $this->level($page)->value;
        }

        return $rights;
    }
}
