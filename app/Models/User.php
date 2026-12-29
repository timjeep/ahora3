<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

#[Fillable(['name', 'email', 'password', 'units', 'cookies', 'country_code', 'timezone', 'locale'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable, PasskeyAuthenticatable, SoftDeletes, TwoFactorAuthenticatable;

    public $incrementing = false;

    public static $unitSelect = [
        'metric' => 'Metric',
        'sae' => 'SAE',
    ];

    public static $cookieSelect = [
        'required' => 'Required',
        'all' => 'All',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (! $user->super_role) {
                $user->super_role = self::SUPERNONE;
            }
        });
    }

    const SUPERNONE = 'none';

    const SUPERADMIN = 'super-admin';

    const DELETED_NAME = 'Deleted user';

    /**
     * Remove personal data. Soft-delete the account when it is still active.
     */
    public function erasePersonalInformation(): void
    {
        DB::transaction(function (): void {
            Password::broker()->deleteToken($this);

            DB::table('sessions')->where('user_id', $this->getKey())->delete();
            $this->passkeys()->delete();

            $attributes = [
                'name' => self::DELETED_NAME,
                'email' => null,
                'email_verified_at' => null,
                'password' => null,
                'remember_token' => null,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'google_id' => null,
                'apple_id' => null,
                'microsoft_id' => null,
                'facebook_id' => null,
                'timezone' => null,
                'country_code' => null,
                'locale' => null,
                'cookies' => null,
                'lastlogin_at' => null,
                'updated_at' => now(),
            ];

            if (! $this->trashed()) {
                $attributes['deleted_at'] = now();
            }

            static::withTrashed()->whereKey($this->getKey())->update($attributes);

            $this->forceFill($attributes);
            $this->syncOriginal();
        });
    }

    /**
     * @return list<string>
     */
    public function getPermissions(): array
    {
        if ($this->isSuperAdmin()) {
            return Role::allPermissions();
        }

        $granted = $this->currentRole()?->permissions ?? [];
        $mode = $this->currentRoleableMode();

        if (! $mode) {
            return [];
        }

        return array_values(array_filter(
            $granted,
            fn (string $permission): bool => ($prefix = $this->modePrefix($permission)) === null || $prefix === $mode,
        ));
    }

    public function isSuperAdmin(): bool
    {
        return $this->super_role === self::SUPERADMIN;
    }

    public function isEditableBy(?self $actor): bool
    {
        if (! $this->isSuperAdmin()) {
            return true;
        }

        return $actor?->isSuperAdmin() === true;
    }

    public function ensureEditableBy(?self $actor): void
    {
        if (! $this->isEditableBy($actor)) {
            abort(403);
        }
    }

    public function currentRoleableMode(): ?string
    {
        return match ($this->current_roleable_type) {
            Contractor::class => Role::LEVEL_CONTRACTOR,
            Client::class => Role::LEVEL_CLIENT,
            default => null,
        };
    }

    /**
     * Current notification/settings context: admin, contractor, or client.
     */
    public function level(): ?string
    {
        if ($this->isSuperAdmin() && session('ui.mode') === Role::LEVEL_ADMIN) {
            return Role::LEVEL_ADMIN;
        }

        return $this->currentRoleableMode()
            ?? ($this->isSuperAdmin() ? Role::LEVEL_ADMIN : null);
    }

    public function effectiveRoleable(): ?Model
    {
        $roleable = $this->currentRoleable;

        return $roleable instanceof Model ? $roleable : null;
    }

    public function hasPermissionFor(string $permission, Model $organization): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($permission === '') {
            return false;
        }

        $assignment = $this->roleAssignments()
            ->where('roleable_type', $organization::class)
            ->where('roleable_id', $organization->getKey())
            ->with('role')
            ->first();

        $role = $assignment?->role;
        if (! $role) {
            return false;
        }

        try {
            $mode = Role::slugForClass($organization::class);
        } catch (\InvalidArgumentException) {
            return false;
        }

        $granted = $role->permissions ?? [];

        foreach ($this->permissionCandidates($permission, $mode) as $candidate) {
            if (! in_array($candidate, $granted, true)) {
                continue;
            }

            $prefix = $this->modePrefix($candidate);
            if ($prefix && $prefix !== $mode) {
                continue;
            }

            return true;
        }

        return false;
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($permission === '') {
            return false;
        }

        $role = $this->currentRole();
        if (! $role) {
            return false;
        }

        $mode = $this->currentRoleableMode();
        $granted = $role->permissions ?? [];

        foreach ($this->permissionCandidates($permission, $mode) as $candidate) {
            if (! in_array($candidate, $granted, true)) {
                continue;
            }

            $prefix = $this->modePrefix($candidate);
            if ($prefix && $mode && $prefix !== $mode) {
                continue;
            }

            return true;
        }

        return false;
    }

    public function checkPermission(string $permission): bool
    {
        if (! $this->hasPermission($permission)) {
            abort(401);
        }

        return true;
    }

    /**
     * Allow the request when the named route prefix matches the active organization mode.
     */
    public function isAuthorized(?string $uiMode): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if (! $this->currentRole()) {
            return false;
        }

        $mode = $this->currentRoleableMode();

        if ($uiMode === 'admin') {
            return false;
        }

        if ($uiMode && $mode && $uiMode !== $mode) {
            return false;
        }

        $routeName = (string) request()->route()?->getName();
        $routeModel = explode('.', $routeName)[0] ?: '';
        $protected = [Role::LEVEL_CONTRACTOR, Role::LEVEL_CLIENT, Role::LEVEL_ADMIN];

        if (in_array($routeModel, $protected, true)) {
            return $uiMode === $routeModel;
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private function permissionCandidates(string $permission, ?string $mode): array
    {
        $candidates = [$permission];

        if ($this->modePrefix($permission)) {
            $candidates[] = explode('.', $permission, 2)[1];
        } elseif ($mode) {
            $candidates[] = $mode.'.'.$permission;
        }

        return array_values(array_unique($candidates));
    }

    private function modePrefix(string $permission): ?string
    {
        foreach ([Role::LEVEL_ADMIN, Role::LEVEL_CONTRACTOR, Role::LEVEL_CLIENT] as $prefix) {
            if (! str_starts_with($permission, $prefix.'.')) {
                continue;
            }

            $remainder = substr($permission, strlen($prefix) + 1);
            if (array_key_exists($remainder, Role::PERMISSION_STRINGS)) {
                return $prefix;
            }
        }

        return null;
    }

    public static function superRoles()
    {
        return [
            self::SUPERNONE => 'None',
            self::SUPERADMIN => 'Super Admin',
        ];
    }

    /**
     * @return list<array{value: string, name: string}>
     */
    public static function superRolesArray(): array
    {
        $roles = [];
        foreach (self::superRoles() as $value => $name) {
            $roles[] = ['value' => $value, 'name' => $name];
        }

        return $roles;
    }

    public function currentRoleable(): MorphTo
    {
        return $this->morphTo('current_roleable', 'current_roleable_type', 'current_roleable_id');
    }

    /**
     * Get the Role for the user's current context (current_roleable_type + current_roleable_id).
     * Uses RoleUser to find the assignment that matches the current roleable.
     */
    public function currentRole(): ?Role
    {
        $assignment = $this->roleAssignments()
            ->where('roleable_type', $this->current_roleable_type)
            ->where('roleable_id', $this->current_roleable_id)
            ->with('role')
            ->first();

        return $assignment?->role;
    }

    /**
     * Role assignments (pivot rows) that point to the "roleable" morph target.
     * Use `->with(['role', 'roleable'])` to retrieve both role + target model.
     */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(RoleUser::class, 'user_id');
    }

    public function menuRoles(string $mode): array
    {
        $roleableType = session()->get('current_roleable_type');
        $roleableId = session()->get('current_roleable_id');
        if ($this->isSuperAdmin()) {
            $roleableName = $this->currentRoleable?->name;
            $roles = $this->roleAssignments()
                ->with('roleable')
                ->get()
                ->map(function ($assignment) use ($roleableType, $roleableId, $mode) {
                    return [
                        'roleable_type' => $assignment->roleable_type,
                        'roleable_id' => $assignment->roleable_id,
                        'roleable_name' => $assignment->roleable ? $assignment->roleable->name : null,
                        'active' => (($assignment->roleable_type === $roleableType) && ($assignment->roleable_id === $roleableId)) && ($mode !== 'admin'),
                    ];
                })
                ->toArray();

            // Add current roleable if not already present
            if ($roleableType && $roleableId) {
                $exists = collect($roles)->contains(function ($role) use ($roleableType, $roleableId) {
                    return $role['roleable_type'] === $roleableType && $role['roleable_id'] === $roleableId;
                });

                if (! $exists) {
                    $roles[] = [
                        'roleable_type' => $roleableType,
                        'roleable_id' => $roleableId,
                        'roleable_name' => $roleableName,
                        'active' => $mode && ($mode !== 'admin'),
                    ];
                }
            }

            return $roles;
        } else {
            return $this->roleAssignments()
                ->with('roleable')
                ->get()
                ->map(function ($assignment) use ($roleableType, $roleableId) {
                    return [
                        'roleable_type' => $assignment->roleable_type,
                        'roleable_id' => $assignment->roleable_id,
                        'roleable_name' => $assignment->roleable ? $assignment->roleable->name : null,
                        'active' => (($assignment->roleable_type === $roleableType) && ($assignment->roleable_id === $roleableId)),
                    ];
                })
                ->toArray();
        }
    }

    public function myRoles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user', 'user_id', 'role_id')
            ->withPivot(['roleable_type', 'roleable_id']);
    }

    public function clients(): MorphToMany
    {
        return $this->morphedByMany(Client::class, 'roleable', 'role_user', 'user_id', 'roleable_id')
            ->using(RoleUser::class)
            ->withPivot('role_id');
    }

    public function contractors(): MorphToMany
    {
        return $this->morphedByMany(Contractor::class, 'roleable', 'role_user', 'user_id', 'roleable_id')
            ->using(RoleUser::class)
            ->withPivot('role_id', 'qualification');
    }
}
