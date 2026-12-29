<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Models\Client;
use App\Models\Contractor;
use App\Models\Country;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AdminUserController extends Controller
{
    use PasswordValidationRules;

    public function userData(Request $request)
    {
        $user = Auth::user();
        if (! $user->isSuperAdmin()) {
            Log::error('AdminUserController::userData invalid role='.$user->super_role);
            abort(401);
        }

        $total = User::withTrashed()->count();
        $query = User::withTrashed();

        if ($request->has('search')) {
            $query->where('name', 'like', '%'.$request->search.'%')
                ->orWhere('email', 'like', '%'.$request->search.'%');
        }
        $this->orderBy($query, $request);

        $filtered = (clone $query)->count();
        $users = $query->get();
        $users->load('contractors', 'clients', 'roleAssignments.role', 'roleAssignments.roleable');

        return response()->json(['data' => $users, 'pagination' => $this->paginate($query, $request, $total, $filtered)]);
    }

    public function userList(Request $request)
    {
        $user = Auth::user();
        if (! $user->isSuperAdmin()) {
            Log::error('AdminUserController::userList invalid role='.$user->super_role);
            abort(401);
        }

        return Inertia::render('admin/user/List', []);
    }

    public function userNew(Request $request)
    {
        $user = Auth::user();
        if (! $user->isSuperAdmin()) {
            Log::error('AdminController::userAdd invalid role='.$user->super_role);
            abort(401);
        }

        $allClients = Client::all();
        foreach ($allClients as $client) {
            $client->availableRoles = $client->getRoles();
        }

        $allContractors = Contractor::all();
        foreach ($allContractors as $contractor) {
            $contractor->availableRoles = $contractor->getRoles();
        }

        // Get super admin roles
        $superRoles = User::superRoles();

        $providers = ['google', 'facebook', 'apple', 'microsoft'];
        $provider_logins = ['email' => ($user->password) ? true : false];
        foreach ($providers as $provider) {
            $provider_logins[$provider] = ! is_null($user->{$provider.'_id'});
        }

        return Inertia::render('admin/user/Edit', [
            'user' => new User,
            'provider_logins' => $provider_logins,
            'allClients' => $allClients,
            'allContractors' => $allContractors,
            'superRoles' => $superRoles,
            'contractorQualifications' => Role::qualificationOptionsForLevel(Role::LEVEL_CONTRACTOR),
            'countries' => Country::countrySelect(),
            'units' => User::$unitSelect,
            'timezones' => timezone_identifiers_list(),
        ]);
    }

    public function userEdit(Request $request, $user_id)
    {
        $user = Auth::user();
        if (! $user->isSuperAdmin()) {
            Log::error('AdminUserController::userEdit invalid role='.$user->super_role);
            abort(401);
        }

        $user = User::withTrashed()->with('contractors', 'clients')->find($user_id);
        if (! $user) {
            abort(404);
        }

        $allClients = Client::all();
        foreach ($allClients as $client) {
            $client->availableRoles = $client->getRoles();
        }

        $allContractors = Contractor::all();
        foreach ($allContractors as $contractor) {
            $contractor->availableRoles = $contractor->getRoles();
        }

        // Get super admin roles
        $superRoles = User::superRoles();

        $providers = ['google', 'facebook', 'apple', 'microsoft'];
        $provider_logins = ['email' => ($user->password) ? true : false];
        foreach ($providers as $provider) {
            $provider_logins[$provider] = ! is_null($user->{$provider.'_id'});
        }

        return Inertia::render('admin/user/Edit', [
            'user' => $user,
            'provider_logins' => $provider_logins,
            'has_mfa' => (bool) $user->two_factor_secret,
            'allClients' => $allClients,
            'allContractors' => $allContractors,
            'superRoles' => $superRoles,
            'contractorQualifications' => Role::qualificationOptionsForLevel(Role::LEVEL_CONTRACTOR),
            'units' => User::$unitSelect,
            'timezones' => timezone_identifiers_list(),
        ]);
    }

    public function userUpdate(Request $request, string $user_id)
    {
        $user = User::withTrashed()->find($user_id);
        if (! $user) {
            abort(404);
        }

        $contractorQualificationRule = ['nullable', 'string'];
        $contractorQualificationKeys = array_keys(Role::qualificationOptionsForLevel(Role::LEVEL_CONTRACTOR));
        if ($contractorQualificationKeys !== []) {
            $contractorQualificationRule[] = Rule::in($contractorQualificationKeys);
        }

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
            'country_code' => [],
            'units' => [],
            'timezone' => [],
            'super_role' => ['nullable', 'in:'.implode(',', array_keys(User::superRoles()))],
            'clients' => ['array'],
            'contractors' => ['array'],
            'contractors.*.qualification' => $contractorQualificationRule,
            'password' => $this->passwordRules(false),
        ]);

        // Update basic user information
        $user->name = $request->name;
        $user->email = $request->email;
        $user->country_code = $request->country_code;
        $user->units = $request->units;
        $user->timezone = $request->timezone;
        $user->super_role = $request->super_role ?? User::SUPERNONE;
        if ($request->disabled) {
            if (! $user->disabled_at) {
                $user->disabled_at = now();
            }
        } else {
            $user->disabled_at = null;
        }
        if ($request->password) {
            $user->password = Hash::make($request->password);
        }
        $user->save();

        // Update client associations
        if ($request->has('clients') && is_array($request->clients)) {
            Log::info('AdminUserController::userUpdate clients', ['clients' => $request->clients]);
            $clientData = [];
            foreach ($request->clients as $client_data) {
                // Validate each client entry has required fields
                if (isset($client_data['client_id'])) {
                    $client = Client::find($client_data['client_id']);
                    $role = $client_data['role'] ?? null;
                    if ($client && ($role === null || $client->hasRole($role))) {
                        $clientData[$client_data['client_id']] = ['role_id' => $role];
                    } else {
                        Log::warning('Invalid client data in user update', [
                            'user_id' => $user->id,
                            'client_data' => $client,
                        ]);
                    }
                }
            }
            $user->clients()->sync($clientData);
        }

        // Update contractor associations
        if ($request->has('contractors') && is_array($request->contractors)) {
            Log::info('AdminUserController::userUpdate contractors', ['contractors' => $request->contractors]);
            $contractorData = [];
            foreach ($request->contractors as $contractor_data) {
                // Validate each contractor entry has required fields
                if (isset($contractor_data['contractor_id'])) {
                    $contractor = Contractor::find($contractor_data['contractor_id']);
                    $role = $contractor_data['role'] ?? null;
                    $qualification = $contractor_data['qualification'] ?? null;
                    if ($qualification === '') {
                        $qualification = null;
                    }
                    if ($contractor && ($role === null || $contractor->hasRole($role))) {
                        $contractorData[$contractor_data['contractor_id']] = [
                            'role_id' => $role,
                            'qualification' => $qualification,
                        ];
                    } else {
                        Log::warning('Invalid contractor data in user update', [
                            'user_id' => $user->id,
                            'contractor_data' => $contractor,
                        ]);
                    }
                }
            }
            $user->contractors()->sync($contractorData);
        }

        return redirect(route('admin.user.list'));
    }

    public function userCreate(Request $request)
    {
        $user = Auth::user();
        if (! $user->isSuperAdmin()) {
            Log::error('AdminUserController::userCreate invalid role='.$user->super_role);
            abort(401);
        }

        $contractorQualificationRule = ['nullable', 'string'];
        $contractorQualificationKeys = array_keys(Role::qualificationOptionsForLevel(Role::LEVEL_CONTRACTOR));
        if ($contractorQualificationKeys !== []) {
            $contractorQualificationRule[] = Rule::in($contractorQualificationKeys);
        }

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'min:8'],
            'country_code' => [],
            'units' => [],
            'timezone' => [],
            'super_role' => ['nullable', 'in:'.implode(',', array_keys(User::superRoles()))],
            'contractors' => ['array'],
            'contractors.*.contractor_id' => ['required', 'exists:contractors,id'],
            'contractors.*.role' => ['nullable'],
            'contractors.*.qualification' => $contractorQualificationRule,
            'clients' => ['array'],
            'clients.*.client_id' => ['required', 'exists:clients,id'],
            'clients.*.role' => ['nullable'],
        ]);

        // Create the user
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'country_code' => $request->country_code,
            'units' => $request->units,
            'timezone' => $request->timezone,
            'super_role' => $request->super_role ?? User::SUPERNONE,
            'email_verified_at' => now(),
        ]);

        // Add contractor associations
        if ($request->has('contractors')) {
            $contractorData = [];
            foreach ($request->contractors as $contractor) {
                $qualification = $contractor['qualification'] ?? null;
                if ($qualification === '') {
                    $qualification = null;
                }
                $contractorData[$contractor['contractor_id']] = [
                    'role_id' => $contractor['role'],
                    'qualification' => $qualification,
                ];
            }
            $user->contractors()->sync($contractorData);
        }

        if ($request->has('clients')) {
            $clientData = [];
            foreach ($request->clients as $client) {
                $clientData[$client['client_id']] = ['role_id' => $client['role']];
            }
            $user->clients()->sync($clientData);
        }

        return redirect(route('admin.user.list'));
    }

    public function userDelete(Request $request, $user_id)
    {
        $user = Auth::user();
        if (! $user->isSuperAdmin()) {
            Log::error('AdminUserController::userDelete invalid role='.$user->super_role);
            abort(401);
        }

        $user = User::find($user_id);
        if (! $user) {
            abort(404);
        }

        $user->contractors()->detach();
        $user->clients()->detach();
        $user->delete();

        return redirect(route('admin.user.list'));
    }

    public function userRestore(Request $request, $user_id)
    {
        $user = Auth::user();
        if (! $user->isSuperAdmin()) {
            Log::error('AdminUserController::userRestore invalid role='.$user->super_role);
            abort(401);
        }

        $user = User::withTrashed()->find($user_id);
        if (! $user) {
            abort(404);
        }

        $user->restore();

        return redirect(route('admin.user.list'));
    }

    public function userErasePersonalInformation(Request $request, string $user_id): RedirectResponse
    {
        $actor = Auth::user();
        if (! $actor->isSuperAdmin()) {
            Log::error('AdminUserController::userErasePersonalInformation invalid role='.$actor->super_role);
            abort(401);
        }

        $user = User::withTrashed()->find($user_id);
        if (! $user) {
            abort(404);
        }

        $user->ensureEditableBy($actor);

        if (! $user->trashed()) {
            abort(422);
        }

        $user->erasePersonalInformation();

        return redirect()->route('admin.user.edit', $user->id);
    }

    public function userForceDelete(Request $request, $user_id)
    {
        $user = Auth::user();
        if (! $user->isSuperAdmin()) {
            Log::error('AdminUserController::userForceDelete invalid role='.$user->super_role);
            abort(401);
        }

        $user = User::withTrashed()->find($user_id);
        if (! $user) {
            abort(404);
        }

        $user->roleAssignments()->delete();

        $user->forceDelete();

        return redirect(route('admin.user.list'));
    }

    public function sendResetPasswordEmail(Request $request, $user_id)
    {
        $user = Auth::user();
        if (! $user->isSuperAdmin()) {
            Log::error('AdminUserController::sendResetPasswordEmail invalid role='.$user->super_role);
            abort(401);
        }

        $targetUser = User::find($user_id);
        if (! $targetUser) {
            return back()->with('error', 'User not found');
        }

        // Send password reset notification
        $targetUser->sendPasswordResetNotification(
            app('auth.password.broker')->createToken($targetUser)
        );

        return back()->with('success', 'Password reset email sent successfully to '.$targetUser->email);
    }

    public function roleData(Request $request)
    {
        $user = Auth::user();
        if (! $user->isSuperAdmin()) {
            Log::error('AdminUserController::roleData invalid role='.$user->super_role);
            abort(401);
        }

        $total = Role::all()->count();
        $query = Role::query();
        $this->orderBy($query, $request);

        $filtered = (clone $query)->count();

        return response()->json([
            'recordsTotal' => $total,
            'recordsFiltered' => $filtered,
            'data' => $query->get(),
        ]);
    }

    public function roleList(Request $request)
    {
        $user = Auth::user();
        if (! $user->isSuperAdmin()) {
            Log::error('AdminUserController::roleList invalid role='.$user->super_role);
            abort(401);
        }

        return Inertia::render('admin/role/List', []);
    }

    public function roleNew(Request $request)
    {
        $user = Auth::user();
        if (! $user->isSuperAdmin()) {
            Log::error('AdminUserController::roleAdd invalid role='.$user->super_role);
            abort(401);
        }

        return Inertia::render('admin/role/Edit', [
            'role' => null,
            'superRoles' => User::superRoles(),
            'availablePermissions' => Role::availablePermissions(),
        ]);
    }

    public function roleEdit(Request $request, $role_id)
    {
        $user = Auth::user();
        if (! $user->isSuperAdmin()) {
            Log::error('AdminUserController::roleEdit invalid role='.$user->super_role);
            abort(401);
        }

        $role = Role::find($role_id);
        if (! $role) {
            abort(404);
        }

        return Inertia::render('admin/role/Edit', [
            'role' => $role,
            'superRoles' => User::superRoles(),
            'availablePermissions' => Role::availablePermissions(),
        ]);
    }

    public function roleCreate(Request $request)
    {
        $user = Auth::user();
        if (! $user->isSuperAdmin()) {
            Log::error('AdminUserController::roleCreate invalid role='.$user->super_role);
            abort(401);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:roles,slug',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string',
        ]);

        $role = new Role;
        $role->name = $request->name;
        $role->slug = $request->slug;
        $role->permissions = $request->permissions ?? [];
        $role->save();

        return redirect(route('admin.role.list'));
    }

    public function roleUpdate(Request $request, $role_id)
    {
        $user = Auth::user();
        if (! $user->isSuperAdmin()) {
            Log::error('AdminUserController::roleUpdate invalid role='.$user->super_role);
            abort(401);
        }

        $role = Role::find($role_id);
        if (! $role) {
            abort(404);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:roles,slug,'.$role_id,
            'permissions' => 'nullable|array',
            'permissions.*' => 'string',
        ]);

        $role->name = $request->name;
        $role->slug = $request->slug;
        $role->permissions = $request->permissions ?? [];
        $role->save();

        return redirect(route('admin.role.list'));
    }

    public function roleDelete(Request $request, $role_id)
    {
        $user = Auth::user();
        if (! $user->isSuperAdmin()) {
            Log::error('AdminUserController::roleDelete invalid role='.$user->super_role);
            abort(401);
        }

        $role = Role::find($role_id);
        if (! $role) {
            abort(404);
        }

        $role->delete();

        return redirect(route('admin.role.list'));
    }
}
