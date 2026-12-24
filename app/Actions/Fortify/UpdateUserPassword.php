<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

class UpdateUserPassword implements UpdatesUserPasswords
{
    public function update(User $user, array $input): void
    {
        Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ], ['current_password.current_password' => 'This is not your current password.'])->validateWithBag('updatePassword');

        $user->forceFill(['password' => $input['password']])->save();
        $user->signOutEverywhere(Session::getId());
    }
}
