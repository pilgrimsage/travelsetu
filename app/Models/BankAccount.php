<?php

namespace App\Models;

class BankAccount extends TenantModel
{
    protected $attributes = ['is_primary' => false];

    protected $hidden = ['account_number'];

    protected function casts(): array
    {
        return ['account_number' => 'encrypted', 'is_primary' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Screens show the last four digits, so the full number is never decrypted for a list.
        static::saving(fn (self $bank) => $bank->account_last4 = substr((string) $bank->account_number, -4));
    }

    /** What a traveller needs to pay by bank transfer. */
    public function lines(): array
    {
        return array_filter(['Bank' => $this->bank_name, 'Account holder' => $this->account_name, 'Account number' => $this->account_number, 'IFSC' => $this->ifsc, 'Branch' => $this->branch]);
    }

    public function asText(): string
    {
        return implode("\n", array_map(fn (string $label, string $value) => "{$label}: {$value}", array_keys($this->lines()), $this->lines()));
    }
}
