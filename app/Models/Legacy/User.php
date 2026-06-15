<?php

namespace App\Models\Legacy;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable
{
    use HasFactory, HasUuids, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    public static $companyRoles = [
        'Admin', 'Manager', 'Consultant', 'Crew',
    ];

    public static $companyPermissions = [
        'analytic',
        'antenna',

        'customer',
        'currency',
        'dashboard',
        'info',
        'job',
        'microwave',
        'quote',
        'site',
        'task',
        'user',
        'vehicle',
        'work',
        'notification',
    ];

    public static $readwrite = ['read', 'write'];

    public static $customerRoles = ['Customer'];

    public static $customerPermissions = [
        'info',
        'dashboard',
        'user',
        'site',
        'report',
        'job',
        'quote',
        'notification',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var string[]
     */
    protected $fillable = [
        'name', 'email', 'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array
     */
    // protected $appends = [
    //    'profile_photo_url',
    // ];

    public function firstLast()
    {
        // dummy, leave it
    }

    public static function myUsers()
    {
        return User::whereRelation('companies', 'company_id', config('company.id'))->get();
    }

    public function getCustomerRoleNames()
    {
        $names = [];
        foreach ($this->getRoleNames()->toArray() as $name) {
            if (! strncasecmp($name, 'Customer ', 7)) {
                $names[] = substr($name, 7);
            }
        }

        return $names;
    }

    public function getCompanyRoleNames()
    {
        $names = [];
        foreach ($this->getRoleNames()->toArray() as $name) {
            if (! strncasecmp($name, 'Company ', 8)) {
                $names[] = substr($name, 8);
            }
        }

        return $names;
    }

    public function companyNames()
    {
        $names = [];
        foreach ($this->companies as $company) {
            $names[] = $company->name;
        }

        return $names;
    }

    public function customerNames()
    {
        $names = [];
        foreach ($this->customers as $customer) {
            $names[] = $customer->name;
        }

        return $names;
    }

    public function apiRoles($prefix)
    {
        $roles = [];
        foreach ($this->roles as $role) {
            $name = $role->name;
            foreach (['Company', 'Customer'] as $prefix) {
                if (strncasecmp($prefix, $name, strlen($prefix)) == 0) {
                    $roles[] = Str::slug(substr($name, strlen($prefix) + 1));
                }
            }
        }

        return $roles;
    }

    public function isSubscribed(string $notification_type)
    {
        return UserSubscribed::where('user_id', $this->id)->where('notification_type', $notification_type)->first() != null;
    }

    public static function subscribed(string $notification_type)
    {
        return UserSubscribed::where('notification_type', $notification_type)->pluck('user_id')->toArray();
    }

    public function syncSubscriptions(string $notification_types)
    {
        UserSubscribed::syncSubscriptions($this->id, $notification_types);
    }

    public function subscriptions()
    {
        return UserSubscribed::where('user_id', $this->id)->pluck('notification_type')->toArray();
    }

    public function apiPermissions()
    {
        $permissions = [];
        foreach ($this->getAllPermissions() as $permission) {
            foreach (['Contractor', 'Client'] as $prefix) {
                $name = $permission->name;
                if (strncasecmp($prefix, $name, strlen($prefix)) == 0) {
                    $permissions[] = Str::slug(substr($name, strlen($prefix) + 1));
                }
            }
        }

        return $permissions;
    }

    public function apiSubscriptions()
    {
        $subscriptions = [];
        foreach ($this->subscriptions() as $notification_type) {
            $subscriptions[$notification_type] = Notification::$notificationStrings[$notification_type];
        }

        return $subscriptions;
    }

    public function isContractorEmployee($company_id = null)
    {
        if (! $company_id) {
            $company_id = config('company.id');
        }

        return in_array($company_id, $this->companies->pluck('id')->toArray());
    }

    public function isClientEmployee($customer_id = null)
    {
        if (! $customer_id) {
            $customer_id = config('customer.id');
        }

        return in_array($customer_id, $this->customers->pluck('id')->toArray());
    }

    public function notifications()
    {
        return $this->belongsToMany(Notification::class);
    }

    public function companies(): MorphToMany
    {
        return $this->morphedByMany(Company::class, 'roleable', 'role_user', 'user_id', 'roleable_id')
            ->using(RoleUser::class)
            ->withPivot('role_id');
    }

    public function customers(): MorphToMany
    {
        return $this->morphedByMany(Customer::class, 'roleable', 'role_user', 'user_id', 'roleable_id')
            ->using(RoleUser::class)
            ->withPivot('role_id');
    }

    public function jobs()
    {
        return $this->belongsToMany(Job::class);
    }

    public function apiUserInfo($prefix = 'Company', $brief = false)
    {
        if ($brief) {
            return ['id' => $this->id, 'email' => $this->email, 'name' => $this->name, 'you' => ($this->id == Auth::id())];
        } else {
            $customers = [];
            foreach ($this->customers as $customer) {
                $customers[] = $customer->apiCustomerInfo(true);
            }

            return ['id' => $this->id, 'email' => $this->email, 'name' => $this->name, 'you' => ($this->id == Auth::id()), 'roles' => $this->apiRoles($prefix), 'permissions' => $this->apiPermissions($prefix), 'subscriptions' => $this->apiSubscriptions(), 'customers' => $customers];
        }
    }

    public static $unitSelect = [
        'metric' => 'Metric',
        'sae' => 'SAE',
    ];

    const SUPERNONE = 'none';

    const SUPERADMIN = 'super-admin';

    const DEVELOPER = 'developer';

    public static function superRolesArray()
    {
        return [
            ['value' => self::SUPERNONE, 'name' => 'None'],
            ['value' => self::SUPERADMIN, 'name' => 'Super Admin'],
            ['value' => self::DEVELOPER, 'name' => 'Developer'],
        ];
    }

    public static function superRoles()
    {
        return [
            self::SUPERNONE => 'None',
            self::SUPERADMIN => 'Super Admin',
            self::DEVELOPER => 'Developer',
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

    public function currentCompany()
    {
        $company = $this->currentRoleable;
        if (! $company || get_class($company) !== Company::class) {
            return null;
        }

        return $company;
    }

    public function currentCustomer()
    {
        $customer = $this->currentRoleable;
        if (! $customer || get_class($customer) !== Customer::class) {
            return null;
        }

        return $customer;
    }

    public function isSuperAdmin()
    {
        return $this->super_role == User::SUPERADMIN;
    }

    public function isDisabled()
    {
        return $this->disabled_at != null;
    }

    public function isAuthorized($ui_mode)
    {
        if ($this->isSuperAdmin()) {
            return true;
        }
        // need to check if the current roleable is equal to the first segment of the route
        $protected_routes = ['company', 'customer'];
        $route_segments = explode('.', (string) request()->route()->getName());
        $route_model = $route_segments[0];

        if (! in_array($route_model, $protected_routes) || ($ui_mode === $route_model)) {
            return true;
        } else {
            Log::info('User is not authorized to access this route', ['route_model' => $route_model, 'ui_mode' => $ui_mode]);

            return false;
        }
    }

    public function getPermissions()
    {
        if ($this->super_role == User::SUPERADMIN) {
            return Role::allPermissions();
        } else {
            $role = $this->currentRole();

            return $role?->permissions ?? [];
        }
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

    public function myRoles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user', 'user_id', 'role_id')
            ->withPivot(['roleable_type', 'roleable_id']);
    }

    public function menuRoles($mode): array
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

    public function mobileRole()
    {
        $token = $this->currentAccessToken();
        if ($token) {
            $tokenMetadata = $token->tokenable->metadata;
            if (isset($tokenMetadata['roleable_type']) && isset($tokenMetadata['roleable_id'])) {
                return ['type' => $tokenMetadata['roleable_type'], 'id' => $tokenMetadata['roleable_id']];
            }
        }
        $model = $this->currentRoleable;
        if ($model) {
            return ['type' => get_class($model), 'id' => $model->id];
        }

        return ['type' => null, 'id' => null];
    }

    public function roles(): MorphToMany
    {
        return $this->belongsToMany(Role::class, 'role_user', 'user_id', 'role_id')
            ->withPivot(['roleable_type', 'roleable_id']);
    }

    /**
     * Role assignments (pivot rows) that point to the "roleable" morph target.
     * Use `->with(['role', 'roleable'])` to retrieve both role + target model.
     */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(RoleUser::class, 'user_id');
    }
}
