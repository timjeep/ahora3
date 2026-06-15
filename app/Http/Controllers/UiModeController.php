<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Contractor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class UiModeController extends Controller
{
    private function dashboard(Request $request, $mode = null)
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return redirect()->route('admin.dashboard');
        } else {
            $mode = $request->session()->get('ui.mode');
            if ($mode) {
                return redirect()->route($mode.'.dashboard');
            } else {
                if ($user->current_roleable_type && $user->current_roleable_id) {
                    $mode = strtolower(str_replace('App\Models\\', '', $user->current_roleable_type));
                    $request->session()->put('ui.mode', $mode);
                    $request->session()->put('current_roleable_type', $user->current_roleable_type);
                    $request->session()->put('current_roleable_id', $user->current_roleable_id);

                    return redirect()->route($mode.'.dashboard');
                } else {
                    $assignedRole = $user->roleAssignments()->with('roleable')->first();
                    if ($assignedRole) {
                        $mode = strtolower(str_replace('App\Models\\', '', $assignedRole->roleable_type));
                        $request->session()->put('ui.mode', $mode);
                        $request->session()->put('current_roleable_type', $assignedRole->roleable_type);
                        $request->session()->put('current_roleable_id', $assignedRole->roleable_id);

                        return redirect()->route($mode.'.dashboard');
                    } else {
                        Log::info('UiModeController::setUiMode - No assigned role found');

                        return redirect()->route('home');
                    }
                }
            }
        }
    }

    public function setDashboard(Request $request)
    {
        // Someone trying to go to dashboard without any prefix (admin/company/customer)
        return $this->dashboard($request);
    }

    public function setUiMode(Request $request)
    {
        Log::info('UiModeController::setUiMode - Request', ['request' => $request->all()]);
        $validated = $request->validate([
            'mode' => ['required', 'string', 'in:contractor,client,admin'],
            'roleableType' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    if ($value !== null) {
                        $allowedTypes = [
                            'contractor',
                            'client',
                            Contractor::class,
                            Client::class,
                        ];
                        if (! in_array($value, $allowedTypes, true)) {
                            Log::info('UiModeController::setUiMode - Invalid roleableType', ['value' => $value, 'allowedTypes' => $allowedTypes]);
                            $fail('The '.$attribute.' must be one of: contractor, client, or a valid model class name.');
                        } else {
                            Log::info('UiModeController::setUiMode - Valid roleableType', ['value' => $value]);
                        }
                    }
                },
            ],
            'roleableId' => ['nullable', 'string', 'uuid'],
        ]);

        $mode = $validated['mode'];
        $user = $request->user();
        $roleableType = isset($validated['roleableType']) ? $validated['roleableType'] : null;
        $roleableId = isset($validated['roleableId']) ? $validated['roleableId'] : null;

        // Only super admins can enter "admin" mode.
        if ($mode === 'admin' && ! $user?->isSuperAdmin()) {
            Log::info('UiModeController::setUiMode - Not super admin');

            return $this->dashboard($request, $mode);
        }

        Log::info('UiModeController::setUiMode - Putting ui.mode into session', ['mode' => $mode, 'roleableType' => $roleableType, 'roleableId' => $roleableId]);

        $request->session()->put('ui.mode', $mode);
        $request->session()->put('current_roleable_type', $roleableType);
        $request->session()->put('current_roleable_id', $roleableId);

        $user = $request->user();
        $user->current_roleable_type = $roleableType;
        $user->current_roleable_id = $roleableId;
        $user->timestamps = false;
        $user->save();

        Log::info('UiModeController::setUiMode - Redirecting to '.$mode.'.dashboard');

        return redirect()->route($mode.'.dashboard');
    }

    public function unitsUpdate(Request $request): RedirectResponse
    {
        $request->user()->units = $request->units;
        $request->user()->save();

        return to_route('appearance.edit');
    }

    public function languageUpdate(Request $request): RedirectResponse
    {
        $request->user()->locale = $request->locale;
        $request->user()->save();

        return to_route('appearance.edit');
    }

    public function cookiesUpdate(Request $request): RedirectResponse
    {
        $request->user()->cookies = $request->boolean('cookies');
        $request->user()->save();

        return to_route('appearance.edit');
    }
}
