<?php

namespace App\Models\Legacy;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    use HasUuids;

    public $incrementing = false;

    // company_id is for company specific roles, otherwise it is null for global roles
    protected $fillable = [
        'name',
        'slug',
        'permissions',
    ];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
        ];
    }

    const LEVEL_ADMIN = 'admin';

    const LEVEL_COMPANY = 'company';

    const LEVEL_CUSTOMER = 'customer';

    const PERMISSION_STRINGS = [
        'user.view' => 'View Users',
        'user.edit' => 'Edit Users',
        'user.invite' => 'Invite Users',

        'company.view' => 'View Companies',
        'company.edit' => 'Edit Companies',

        'customer.view' => 'View Customers',
        'customer.edit' => 'Edit Customers',

        'site.view' => 'View Sites',
        'site.edit' => 'Edit Sites',

        'project.view' => 'View Projects',
        'project.edit' => 'Edit Projects',

        'job.view' => 'View Jobs',
        'job.edit' => 'Edit Jobs',
        'job.do' => 'Do Jobs',

        'role.view' => 'View Roles',
        'role.edit' => 'Edit Roles',

        'image.view' => 'View Images',

        'dashboard.view' => 'View Dashboard',
    ];

    const PERMISSIONS = [
        self::LEVEL_ADMIN => [
            'dashboard.view',
            'user.view',
            'user.edit',
            'user.invite',
            'company.view',
            'company.edit',
            'customer.view',
            'customer.edit',
            'role.view',
            'role.edit',
            'image.view',
        ],
        self::LEVEL_COMPANY => [
            'dashboard.view',
            'user.view',
            'user.edit',
            'user.invite',
            'company.view',
            'company.edit',
            'customer.view',
            'customer.edit',
            'site.view',
            'site.edit',
            'project.view',
            'project.edit',
            'company.view',
            'company.edit',
            'job.view',
            'job.edit',
        ],
        self::LEVEL_CUSTOMER => [
            'dashboard.view',
            'user.view',
            'user.edit',
            'user.invite',
            'customer.view',
            'customer.edit',
            'site.view',
            'project.view',
            'project.edit',
            'company.view',
            'company.edit',
            'job.view',
            'job.edit',
            'job.do',
        ],
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Get all available permissions in the system
     * Returns:
     * - when $level is provided: ['slug' => 'Display Name']
     * - when $level is null: [level => ['slug' => 'Display Name']]
     */
    public static function availablePermissions(?string $level = null): array
    {
        if ($level === null) {
            $result = [];
            foreach (self::PERMISSIONS as $lvl => $slugs) {
                $result[$lvl] = [];
                foreach ($slugs as $slug) {
                    $result[$lvl][$slug] = self::PERMISSION_STRINGS[$slug] ?? $slug;
                }
            }

            return $result;
        }

        $slugs = self::PERMISSIONS[$level] ?? [];
        $result = [];
        foreach ($slugs as $slug) {
            $result[$slug] = self::PERMISSION_STRINGS[$slug] ?? $slug;
        }

        return $result;
    }

    public function availableSuperPermissions(): array
    {
        return [

            // User Management
            'user.view' => 'View Users',
            'user.edit' => 'Edit Users',
            'user.invite' => 'Invite Users',

            // System Administration
            'system.settings',
        ];
    }

    public static function allPermissions(): array
    {
        $all = [];
        foreach (self::PERMISSIONS as $level => $slugs) {
            foreach ($slugs as $slug) {
                $all[] = $level.'.'.$slug;
            }
        }

        return $all;
    }

    /**
     * Get all valid permission slugs defined in the Role model.
     * Used for validation that permission checks in the codebase reference existing permissions.
     */
    public static function validPermissionSlugs(): array
    {
        $fromStrings = array_keys(self::PERMISSION_STRINGS);
        $fromPermissions = [];
        foreach (self::PERMISSIONS as $slugs) {
            foreach ($slugs as $slug) {
                $fromPermissions[] = $slug;
            }
        }

        return array_values(array_unique(array_merge($fromStrings, $fromPermissions)));
    }

    /**
     * Check if this role has a specific permission
     */
    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions ?? []);
    }

    /**
     * Add a permission to this role
     */
    public function addPermission(string $permission): void
    {
        $permissions = $this->permissions ?? [];
        if (! in_array($permission, $permissions)) {
            $permissions[] = $permission;
            $this->permissions = $permissions;
            $this->save();
        }
    }

    /**
     * Remove a permission from this role
     */
    public function removePermission(string $permission): void
    {
        $permissions = $this->permissions ?? [];
        $this->permissions = array_values(array_diff($permissions, [$permission]));
        $this->save();
    }
}
