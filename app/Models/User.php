<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

#[Fillable(['name', 'email', 'password', 'units', 'country_code', 'timezone'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    public $incrementing = false;

    public static $unitSelect = [
        'metric' => 'Metric',
        'sae' => 'SAE',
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

    const SUPERNONE = 'none';

    const SUPERADMIN = 'super-admin';

    public function getPermissions()
    {
        if ($this->super_role == User::SUPERADMIN) {
            return Role::allPermissions();
        } else {
            $role = $this->currentRole();

            return $role?->permissions ?? [];
        }
    }

    public function isSuperAdmin()
    {
        return $this->super_role == 'super-admin';
    }

    public function hasPermission($permission)
    {
        // Super admins have all permissions
        if ($this->isSuperAdmin()) {
            return true;
        }

        return true;
        $role = $this->currentRole();

        if (! $role) {
            return false;
        }

        return $role->hasPermission($permission);
    }

    public function checkPermission($permission)
    {
        if (! $this->hasPermission($permission)) {
            abort(401);
        }

        return true;
    }

    public static function superRoles()
    {
        return [
            self::SUPERNONE => 'None',
            self::SUPERADMIN => 'Super Admin',
        ];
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
