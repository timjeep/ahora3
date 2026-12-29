<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Models\Client;
use App\Models\Contractor;
use App\Models\Invitation;
use App\Models\Role;
use App\Models\User;
use App\Services\OrganizationNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class InvitationController extends Controller
{
    use PasswordValidationRules;

    public function __construct(private OrganizationNotifier $organizations) {}

    /**
     * Show the invitation form
     */
    public function adminInvitationNew()
    {
        $user = Auth::user();

        return Inertia::render('admin/user/Invite', [
            'roles' => Role::all(),
            'superRoles' => User::superRolesArray(),
            'canCreateSuperAdmin' => $user->isSuperAdmin(),
        ]);
    }

    /**
     * Send an invitation
     */
    public function adminInvitationCreate(Request $request)
    {
        $user = Auth::user();

        $validator = Validator::make($request->all(), [
            'email' => 'required|email|max:255',
            'invitable_type' => 'required|in:contractor,client,super',
            'contractor_id' => 'nullable|exists:contractors,id',
            'client_id' => 'nullable|exists:clients,id',
            'role_id' => 'nullable|exists:roles,id',
            'super_role' => 'nullable|in:'.implode(',', array_keys(User::superRoles())),
        ]);

        $invitableType = $request->invitable_type === 'client' ? Client::class : Contractor::class;
        $invitableId = $request->invitable_type === 'client' ? $request->client_id : $request->contractor_id;
        $superRole = $request->invitable_type === 'super'
            ? User::SUPERADMIN
            : ($request->super_role ?? User::SUPERNONE);

        $validator->after(function ($validator) use ($request, $invitableType, $invitableId) {
            if (! $invitableId) {
                $validator->errors()->add('email', 'Choose an organization for this invitation.');

                return;
            }

            $existingUser = User::where('email', $request->email)->first();
            if ($existingUser && $existingUser->roleAssignments()->where('roleable_type', $invitableType)->where('roleable_id', $invitableId)->exists()) {
                $validator->errors()->add('email', 'This user is already a member of the selected organization.');
            }

            $existingInvitation = Invitation::where('email', $request->email)
                ->where('invitable_type', $invitableType)
                ->where('invitable_id', $invitableId)
                ->whereNull('accepted_at')
                ->where('expires_at', '>', now())
                ->first();

            if ($existingInvitation) {
                $validator->errors()->add('email', 'There is already a pending invitation for this email address.');
            }
        });

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $invitation = Invitation::create([
            'invitable_type' => $invitableType,
            'invitable_id' => $invitableId,
            'invited_by' => $user->id,
            'email' => $request->email,
            'role_id' => $request->role_id,
            'super_role' => $superRole,
        ]);

        $this->sendInvitationEmail($invitation);

        return redirect()->route('admin.user.list')->with('success', 'Invitation sent successfully!');
    }

    public function invitationNew(Request $request)
    {
        $user = Auth::user();
        $model = $request->user()->currentRoleable;
        if (! $model) {
            abort(404);
        }

        $roles = $model->getRoles();

        return Inertia::render('user/Invite', [
            'name' => $model->name,
            'roles' => $roles,
        ]);
    }

    /**
     * Send an invitation
     */
    public function invitationCreate(Request $request)
    {
        $request->user()->checkPermission('user.invite');
        $model = $request->user()->currentRoleable;
        if (! $model) {
            abort(404);
        }
        $user = Auth::user();

        $roles = array_keys($model->getRoles());

        $validator = Validator::make($request->all(), [
            'email' => 'required|email|max:255',
            'role_id' => ['required', Rule::in($roles)],
        ]);

        // Add custom validation logic
        $validator->after(function ($validator) use ($request, $model) {
            // Check if user already exists
            $existingUser = User::where('email', $request->email)->first();
            if ($existingUser) {
                if (! $existingUser->isEditableBy($request->user())) {
                    $validator->errors()->add('email', 'Super admin accounts can only be changed by a super admin.');
                }

                // Check if user is already in the organization
                if ($existingUser->roleAssignments()->where('roleable_type', get_class($model))->where('roleable_id', $model->id)->exists()) {
                    $validator->errors()->add('email', 'This user is already a member of this organization.');
                }
            }

            // Check if there's already a pending invitation
            $existingInvitation = Invitation::where('email', $request->email)
                ->where('invitable_type', get_class($model))
                ->where('invitable_id', $model->id)
                ->where('accepted_at', null)
                ->where('expires_at', '>', now())
                ->first();

            if ($existingInvitation) {
                $validator->errors()->add('email', 'There is already a pending invitation for this email address.');
            }
        });

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        // Create the invitation
        $invitation = Invitation::create([
            'invitable_type' => get_class($model),
            'invitable_id' => $model->id,
            'invited_by' => $user->id,
            'email' => $request->email,
            'role_id' => $request->role_id,
            'super_role' => User::SUPERNONE,
        ]);

        // Send invitation email
        $this->sendInvitationEmail($invitation);

        return redirect()->route('user.list')->with('success', 'Invitation sent successfully!');
    }

    /**
     * Show the invitation acceptance form
     */
    public function show(string $token)
    {
        $invitation = Invitation::where('token', $token)->first();

        if (! $invitation || ! $invitation->isValid()) {
            return Inertia::render('auth/InvitationExpired');
        }

        return Inertia::render('auth/AcceptInvitation', [
            'invitation' => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'invitable' => $invitation->invitable?->name,
                'role' => $invitation->role?->name,
                'super_role' => $invitation->super_role,
                'inviter' => $invitation->inviter->name,
            ],
            'token' => $token,
        ]);
    }

    /**
     * Accept the invitation and register the user
     */
    public function accept(Request $request, string $token)
    {
        $invitation = Invitation::where('token', $token)->first();

        if (! $invitation || ! $invitation->isValid()) {
            return back()->withErrors(['invitation' => 'Invalid or expired invitation.']);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'password' => $this->passwordRules(),
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        // Check if user already exists
        $existingUser = User::where('email', $invitation->email)->first();

        if ($existingUser) {
            // User exists, check if they're already a member of this organization
            $existingMembership = $existingUser->roleAssignments()
                ->where('roleable_id', $invitation->invitable_id)
                ->where('roleable_type', $invitation->invitable_type)
                ->first();

            if ($existingMembership) {
                // User is already a member, update their role
                $existingMembership->update([
                    'role_id' => $invitation->role_id,
                ]);
            } else {
                // User is not a member, add them to the organization
                $existingUser->roleAssignments()->create([
                    'role_id' => $invitation->role_id,
                    'roleable_type' => $invitation->invitable_type,
                    'roleable_id' => $invitation->invitable_id,
                ]);
            }

            if ($invitation->super_role === User::SUPERADMIN) {
                $existingUser->forceFill(['super_role' => User::SUPERADMIN])->save();
            }

            $user = $existingUser;
        } else {
            // Create new user
            $user = User::query()->create([
                'name' => $request->name,
                'email' => $invitation->email,
                'password' => $request->password,
            ]);
            $user->forceFill([
                'email_verified_at' => now(),
                'super_role' => $invitation->super_role ?: User::SUPERNONE,
            ])->save();

            // Add user to organization
            $user->roleAssignments()->create([
                'role_id' => $invitation->role_id,
                'roleable_type' => $invitation->invitable_type,
                'roleable_id' => $invitation->invitable_id,
            ]);
        }

        // Mark invitation as accepted
        $invitation->markAsAccepted();
        $invitation->load(['inviter', 'invitable']);
        $this->organizations->invitationAccepted($invitation, $user);

        $user->current_roleable_type = $invitation->invitable_type;
        $user->current_roleable_id = $invitation->invitable_id;
        $user->save();

        // Log the user in
        Auth::login($user);

        session()->put('current_roleable_type', $invitation->invitable_type);
        session()->put('current_roleable_id', $invitation->invitable_id);
        config(['current_roleable_type' => $invitation->invitable_type, 'current_roleable_id' => $invitation->invitable_id]);

        return redirect()->route('home')->with('success', 'Welcome! You have successfully joined the organization.');
    }

    /**
     * Send invitation email
     */
    private function sendInvitationEmail(Invitation $invitation)
    {
        $invitationUrl = route('invitation.show', $invitation->token);

        // Eager load relationships needed in the email view
        $invitation->load(['inviter', 'invitable', 'role']);

        Mail::send('emails.invitation', [
            'invitation' => $invitation,
            'invitationUrl' => $invitationUrl,
        ], function ($message) use ($invitation) {
            $message->to($invitation->email)
                ->subject('You\'re invited to join '.$invitation->invitable->name.' on '.config('app.name'));
        });
    }
}
