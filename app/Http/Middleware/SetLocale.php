<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        // Priority: URL param > User DB > Session > App default
        $locale = $request->query('lang')
            ?? ($request->user()?->locale ?? null)
            ?? $request->session()->get('locale')
            ?? config('app.locale');

        if (is_string($locale)) {
            app()->setLocale($locale);
            // Always store the resolved locale into session so it persists across navigations
            $request->session()->put('locale', $locale);
        }

        return $next($request);
    }
}
