<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Something the person can understand and act on. The message is shown to them
 * as it is, so write it in plain words. It is not reported as an error.
 */
class UserFacing extends RuntimeException
{
    public function report(): bool
    {
        return true;
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $this->getMessage()], 422);
        }

        // The error bag keeps a half-filled form open, the flash message shows the text.
        return back()->with('error', $this->getMessage())->withErrors(['form' => $this->getMessage()]);
    }
}
