<?php

namespace App\Http\Middleware;

use App\Models\Contractor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class UserRoles
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next)
    {
        if (app()->runningUnitTests()) {
            return $next($request);
        }

        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        $ui_mode = $request->session()->get('ui.mode');
        $current_roleable_type = $request->session()->get('current_roleable_type');
        $current_roleable_id = $request->session()->get('current_roleable_id');

        if (! $current_roleable_type || ! $current_roleable_id) {
            // Not in session, so check user
            if ($user->current_roleable_type && $user->current_roleable_id) {
                $current_roleable_type = $user->current_roleable_type;
                $current_roleable_id = $user->current_roleable_id;
                $request->session()->put('current_roleable_type', $current_roleable_type);
                $request->session()->put('current_roleable_id', $current_roleable_id);
            } else {
                // No role assignment, so check if any roles available
                $roleAssignment = $user->roleAssignments()->with('roleable')->first();
                if ($roleAssignment) {
                    $current_roleable_type = $roleAssignment->roleable_type;
                    $current_roleable_id = $roleAssignment->roleable_id;
                    $request->session()->put('current_roleable_type', $current_roleable_type);
                    $request->session()->put('current_roleable_id', $current_roleable_id);
                } elseif ($user->isSuperAdmin()) {
                    // No roles assigned, if its a super admin, use the first contractor.  There is always a contractor.
                    $contractor = Contractor::first();
                    if ($contractor) {
                        $current_roleable_type = Contractor::class;
                        $current_roleable_id = $contractor->id;
                        $request->session()->put('current_roleable_type', $current_roleable_type);
                        $request->session()->put('current_roleable_id', $current_roleable_id);
                    }
                }
            }
        }
        if (! $current_roleable_type || ! $current_roleable_id) {
            Log::error('UserRoles::handle - No current_roleable_type or current_roleable_id in config');

            // return $next($request);
            return $this->logout($request, 'No role assignment found. Please contact your administrator. If you are a new user, please contact your administrator to be added to the system.');
        }
        $modelMode = strtolower(str_replace('App\Models\\', '', $current_roleable_type));
        if (($ui_mode != 'admin') && ($ui_mode != $modelMode)) {
            $request->session()->put('ui.mode', $modelMode);
            $ui_mode = $modelMode;
        }
        $model = $current_roleable_type::find($current_roleable_id);
        if (! $model) {
            Log::error('UserRoles::handle - No model found for current_roleable_type: '.$current_roleable_type.' and current_roleable_id: '.$current_roleable_id);

            return $this->logout($request, 'Your organization or role could not be found. Please contact your administrator.');
        }
        if ($user->current_roleable_type != $current_roleable_type || $user->current_roleable_id != $current_roleable_id) {
            // This request follows the session. Leave the saved organization alone so another
            // open session cannot overwrite it, and keep the attributes clean so a later save
            // of this user does not persist the session value by accident.
            $user->current_roleable_type = $current_roleable_type;
            $user->current_roleable_id = $current_roleable_id;
            $user->unsetRelation('currentRoleable');
            $user->syncOriginalAttributes(['current_roleable_type', 'current_roleable_id']);
        }

        config(['current_roleable_type' => $current_roleable_type, 'current_roleable_id' => $current_roleable_id, $modelMode => $model]);

        $segment = $request->segment(1);

        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        if (($segment == 'admin')) {
            Log::error('UserRoles::handle - No admin access for user: '.$user->id);
            abort(401);
        }

        if ($user->isAuthorized($ui_mode)) {
            return $next($request);
        } else {
            Log::error('UserRoles::handle - User '.$user->id.' is not authorized to access this route');

            return $this->logout($request, 'You do not have permission to access this area. Please contact your administrator.');
        }

        return $next($request);
    }

    /**
     * Log the user out of the application.
     */
    protected function logout(Request $request, $message = null)
    {
        Auth::guard('web')->logout();

        $request->session()->forget(['state']);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('error', $message);
    }
}
