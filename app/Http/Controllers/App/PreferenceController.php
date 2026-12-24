<?php

namespace App\Http\Controllers\App;

use App\Enums\Page;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Small choices that follow a person to every device: theme, pinned pages, menu.
 */
class PreferenceController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'theme' => ['sometimes', Rule::in(['light', 'dark'])],
            'menu' => ['sometimes', Rule::in(['full', 'icons', 'hidden'])],
            'favourites' => ['sometimes', 'array', 'max:8'],
            'favourites.*' => [Rule::enum(Page::class)],
            'bubble' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        $user->update(['preferences' => array_merge($user->preferences ?? [], $data)]);

        return $this->done();
    }
}
