<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Team\TeamDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** A new team member opens the link from their invitation and picks a password. */
class InvitationController extends Controller
{
    public function __construct(private readonly TeamDesk $team) {}

    public function show(string $token): Response
    {
        $invitation = $this->team->find($token);

        return Inertia::render('auth/Invitation', [
            'token' => $token,
            'invitation' => $invitation ? ['agency' => $invitation->agency->name, 'role' => $invitation->role->name, 'name' => $invitation->name, 'email' => $invitation->email, 'expires_at' => $invitation->expires_at] : null,
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->team->find($token);
        if ($invitation === null) {
            return back()->with('error', 'This invitation has ended or was already used. Ask for a new one.');
        }
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:30'], 'password' => ['required', 'confirmed', Password::default()]], ['name.required' => 'Type your name.', 'password.confirmed' => 'The two passwords are not the same.']);

        $user = $this->team->accept($invitation, $data);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('home')->with('success', "Welcome to {$invitation->agency->name}.");
    }
}
