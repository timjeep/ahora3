<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\CookiesUpdateRequest;
use App\Http\Requests\Settings\LanguageUpdateRequest;
use App\Http\Requests\Settings\UnitsUpdateRequest;
use Illuminate\Http\RedirectResponse;

class PreferencesController extends Controller
{
    public function update(LanguageUpdateRequest $request): RedirectResponse
    {
        $locale = $request->string('locale')->toString();

        $request->user()->locale = $locale;
        $request->user()->save();

        $request->session()->put('locale', $locale);
        app()->setLocale($locale);

        return to_route('preferences.edit');
    }

    public function updateUnits(UnitsUpdateRequest $request): RedirectResponse
    {
        $request->user()->units = $request->string('units')->toString();
        $request->user()->save();

        return to_route('preferences.edit');
    }

    public function updateCookies(CookiesUpdateRequest $request): RedirectResponse
    {
        $request->user()->cookies = $request->string('cookies')->toString();
        $request->user()->save();

        return back();
    }
}
