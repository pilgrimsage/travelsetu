<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;

abstract class Controller
{
    /** Go back to the same page with a short message, and data the page may need. */
    protected function done(?string $message = null, mixed $data = null): RedirectResponse
    {
        return back(303)->with(array_filter(['success' => $message, 'data' => $data], fn ($value) => $value !== null));
    }
}
