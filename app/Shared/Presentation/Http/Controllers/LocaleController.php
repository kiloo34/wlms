<?php

namespace App\Shared\Presentation\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController
{
    public function update(Request $request): RedirectResponse
    {
        /** @var array<string, string> $availableLocales */
        $availableLocales = config('app.available_locales', [
            'en' => 'English',
            'id' => 'Indonesia',
        ]);

        $locale = $request->validate([
            'locale' => ['required', 'string', Rule::in(array_keys($availableLocales))],
        ])['locale'];

        if (auth()->check()) {
            auth()->user()->update(['locale' => $locale]);
        }

        session(['locale' => $locale]);

        return back();
    }
}
