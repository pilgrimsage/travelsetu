<?php

namespace App\Enums;

enum Channel: string
{
    case WhatsApp = 'whatsapp';
    case Email = 'email';
    case Instagram = 'instagram';
    case Facebook = 'facebook';
    case Website = 'website';
    case Phone = 'phone';
    case Sms = 'sms';
    case WalkIn = 'walk_in';

    public function label(): string
    {
        return match ($this) {
            self::WhatsApp => 'WhatsApp',
            self::Email => 'Email',
            self::Instagram => 'Instagram',
            self::Facebook => 'Facebook',
            self::Website => 'Website',
            self::Phone => 'Phone',
            self::Sms => 'SMS',
            self::WalkIn => 'Walk-in',
        };
    }

    /** Channels that carry a two-way conversation in the inbox. */
    public static function inbox(): array
    {
        return [self::WhatsApp, self::Email, self::Instagram, self::Facebook];
    }

    /** Meta only lets a business answer inside this window without a template. */
    public function hasReplyWindow(): bool
    {
        return in_array($this, [self::WhatsApp, self::Instagram, self::Facebook], true);
    }
}
