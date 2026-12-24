<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The admin's own password and sign-in code. */
class AccountController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('platform/Account', ['me' => fn () => $request->user()->only(['name', 'email']) + ['two_factor' => $request->user()->twoFactorState()]]);
    }
}
