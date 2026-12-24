<?php

namespace App\Enums;

/**
 * What a role may do on a page. Each level includes the ones below it.
 */
enum AccessLevel: int
{
    case None = 0;
    case Viewer = 1;
    case Maker = 2;
    case Checker = 3;

    public function label(): string
    {
        return match ($this) {
            self::None => 'No access',
            self::Viewer => 'Viewer',
            self::Maker => 'Maker',
            self::Checker => 'Checker',
        };
    }

    public static function fromName(string $name): self
    {
        return match (strtolower($name)) {
            'view', 'viewer' => self::Viewer,
            'make', 'maker', 'edit' => self::Maker,
            'check', 'checker', 'approve' => self::Checker,
            default => self::from((int) $name),
        };
    }
}
