<?php

namespace App\Http\Responses;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;

/** The same answer for every address, so nobody can find out who has an account. */
class ResetLinkResponse implements FailedPasswordResetLinkRequestResponse, Responsable, SuccessfulPasswordResetLinkRequestResponse
{
    public function toResponse($request): JsonResponse|RedirectResponse
    {
        return $request->wantsJson() ? response()->json(['message' => __('passwords.sent')]) : back()->with('status', __('passwords.sent'));
    }
}
