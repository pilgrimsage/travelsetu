<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Someone who mistyped their address never gets our link, and the app stays
 * shut without it. On the waiting page they can type the right one.
 */
class EmailAddressController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->hasVerifiedEmail(), 404);

        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'password' => ['required', 'current_password:web'],
        ], ['email.unique' => 'Another account already uses this email.', 'password.*' => 'This is not your password.']);
        $user->changeEmail($data['email']);

        return back(303)->with('status', 'verification-link-sent');
    }
}
