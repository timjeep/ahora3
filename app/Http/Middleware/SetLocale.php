<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        $supported = config('app.supported_locales', ['en']);
        $candidates = [
            $request->query('lang'),
            $request->user()?->locale,
            $request->session()->get('locale'),
            config('app.locale'),
        ];

        $locale = collect($candidates)->first(
            fn (mixed $candidate): bool => is_string($candidate) && in_array($candidate, $supported, true),
        );

        if (is_string($locale)) {
            app()->setLocale($locale);
            $request->session()->put('locale', $locale);
        }

        return $next($request);
    }
}
