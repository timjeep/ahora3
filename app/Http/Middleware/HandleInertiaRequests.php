<?php

namespace App\Http\Middleware;

use App\Models\Contractor;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $uiMode = $request->session()->get('ui.mode') ?? 'contractor';
        $brandContractor = $request->attributes->get('brand_contractor');

        return [
            ...parent::share($request),
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'info' => $request->session()->get('info'),
                'message' => $request->session()->get('message'),
            ],
            'locale' => app()->getLocale(),
            'fallbackLocale' => config('app.fallback_locale', 'en'),
            'supported_locales' => config('app.supported_locales', ['en']),
            'locale_names' => config('app.locale_names', ['en' => 'English']),
            'name' => config('app.name'),
            'brand' => $brandContractor instanceof Contractor ? $brandContractor->brandPayload() : null,
            'auth' => [
                'user' => $user,
                'permissions' => $user?->getPermissions() ?? [],
            ],
            'menu' => [
                'mode' => $uiMode,
                'roles' => $user?->menuRoles($uiMode),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'routeName' => $request->route()?->getName(),
            'debug' => config('app.env') == 'local',
            'google' => [
                'maps' => [
                    'key' => config('services.google.mapkey'),
                    'mapId' => config('services.google.mapid'),
                ],
            ],
        ];
    }
}
