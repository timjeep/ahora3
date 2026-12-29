<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\NotificationPreferencesUpdateRequest;
use App\Models\NotificationPreference;
use App\Support\NotificationCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationsController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $level = $user->level();
        $available = NotificationCatalog::availableFor($user);
        $stored = $level ? NotificationPreference::getUserPreferences($user->id, $level) : [];

        $preferences = [];
        foreach (array_keys($available) as $type) {
            $preferences[$type] = (bool) ($stored[$type]['enabled'] ?? NotificationPreference::getDefaultPreferences($type)['enabled']);
        }

        return Inertia::render('settings/Notifications', [
            'level' => $level,
            'types' => $available,
            'preferences' => $preferences,
        ]);
    }

    public function update(NotificationPreferencesUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $level = $user->level();
        $available = NotificationCatalog::availableFor($user);
        $submitted = $request->validated('preferences');

        foreach (array_keys($available) as $type) {
            NotificationPreference::setPreferences(
                $user->id,
                $type,
                ['enabled' => (bool) ($submitted[$type] ?? false)],
                $level,
            );
        }

        return to_route('notifications.edit');
    }
}
