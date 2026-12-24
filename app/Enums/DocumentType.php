<?php

namespace App\Enums;

/**
 * Identity papers a traveller can be asked for.
 */
enum DocumentType: string
{
    case Passport = 'passport';
    case Visa = 'visa';
    case Aadhaar = 'aadhaar';
    case Pan = 'pan';
    case VoterId = 'voter_id';
    case Photo = 'photo';
    case BirthCertificate = 'birth_certificate';
    case Insurance = 'insurance';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Passport => 'Passport',
            self::Visa => 'Visa',
            self::Aadhaar => 'Aadhaar',
            self::Pan => 'PAN',
            self::VoterId => 'Voter ID',
            self::Photo => 'Photo',
            self::BirthCertificate => 'Birth certificate',
            self::Insurance => 'Travel insurance',
            self::Other => 'Other paper',
        };
    }

    public function expires(): bool
    {
        return in_array($this, [self::Passport, self::Visa, self::Insurance], true);
    }
}
