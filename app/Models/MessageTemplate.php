<?php

namespace App\Models;

class MessageTemplate extends TenantModel
{
    protected $attributes = ['approval' => 'none', 'language' => 'en', 'category' => 'marketing'];

    /** The text with its placeholders filled in. */
    public function textWith(array $values): string
    {
        return (string) preg_replace_callback('/\{(\w+)\}/', fn (array $found) => (string) ($values[$found[1]] ?? ''), $this->body);
    }
}
