<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/** Platform admins run TravelSetu itself. They belong to no agency. */
#[Signature('platform:admin {email? : The email they sign in with}')]
#[Description('Create a platform admin, who manages agencies and plans')]
class MakePlatformAdmin extends Command
{
    public function handle(): int
    {
        $data = [
            'email' => mb_strtolower(trim($this->argument('email') ?? text('Email', required: true))),
            'name' => text('Name', required: true),
            'password' => password('Password', required: true),
        ];
        $check = Validator::make($data, ['email' => ['required', 'email', 'max:255', Rule::unique('users')], 'name' => ['required', 'string', 'max:120'], 'password' => ['required', Password::default()]]);
        if ($check->fails()) {
            array_map($this->error(...), $check->errors()->all());

            return self::FAILURE;
        }

        $user = new User($data);
        $user->forceFill(['is_platform_admin' => true, 'email_verified_at' => now()])->save();
        $this->info("{$user->name} can sign in at ".route('login').'. Switch on the sign-in code under Account.');

        return self::SUCCESS;
    }
}
