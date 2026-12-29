<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    use HasUuids;

    public $incrementing = false;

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

    const LEVEL_CLIENT = 'client';

    const LEVEL_CONTRACTOR = 'contractor';

    const PERMISSION_STRINGS = [
        'user.view' => 'permissions.user.view',
        'user.edit' => 'permissions.user.edit',
        'user.invite' => 'permissions.user.invite',
        'user.organization.new' => 'permissions.user.organization.new',

        'contractor.view' => 'permissions.contractor.view',
        'contractor.edit' => 'permissions.contractor.edit',

        'client.view' => 'permissions.client.view',
        'client.edit' => 'permissions.client.edit',

        'site.view' => 'permissions.site.view',
        'site.edit' => 'permissions.site.edit',

        'project.view' => 'permissions.project.view',
        'project.edit' => 'permissions.project.edit',

        'survey.view' => 'permissions.survey.view',
        'survey.edit' => 'permissions.survey.edit',
        'survey.do' => 'permissions.survey.do',
        'survey.request' => 'permissions.survey.request',
        'survey_request.view' => 'permissions.survey_request.view',
        'survey_request.create' => 'permissions.survey_request.create',

        'form.view' => 'permissions.form.view',
        'form.edit' => 'permissions.form.edit',

        'job.view' => 'permissions.job.view',
        'job.edit' => 'permissions.job.edit',
        'job.do' => 'permissions.job.do',
        'report.view' => 'permissions.report.view',
        'job_report.view' => 'permissions.job_report.view',

        'quote.view' => 'permissions.quote.view',
        'quote.edit' => 'permissions.quote.edit',
        'invoice.view' => 'permissions.invoice.view',
        'invoice.edit' => 'permissions.invoice.edit',
        'material.view' => 'permissions.material.view',
        'connection.contractor.view' => 'permissions.connection.contractor.view',
        'connection.client.view' => 'permissions.connection.client.view',

        'role.view' => 'permissions.role.view',
        'role.edit' => 'permissions.role.edit',
        'setting.view' => 'permissions.setting.view',

        'image.view' => 'permissions.image.view',

        'dashboard.view' => 'permissions.dashboard.view',
    ];

    const PERMISSIONS = [
        self::LEVEL_ADMIN => [
            'dashboard.view',
            'user.view',
            'user.edit',
            'user.invite',
            'user.organization.new',
            'contractor.view',
            'client.view',
            'role.view',
            'role.edit',
            'setting.view',
            'image.view',
        ],
        self::LEVEL_CONTRACTOR => [
            'dashboard.view',
            'user.view',
            'user.edit',
            'user.invite',
            'user.organization.new',
            'contractor.edit',
            'client.view',
            'client.edit',
            'site.view',
            'site.edit',
            'form.view',
            'form.edit',
            'job.view',
            'job.edit',
            'job.do',
            'report.view',
            'job_report.view',
            'quote.view',
            'quote.edit',
            'invoice.view',
            'invoice.edit',
        ],
        self::LEVEL_CLIENT => [
            'dashboard.view',
            'user.view',
            'user.edit',
            'user.invite',
            'user.organization.new',
            'client.view',
            'client.edit',
            'site.view',
            'site.edit',
            'job.view',
            'report.view',
            'job_report.view',
            'quote.view',
            'invoice.view',
        ],
    ];

    public const QUALIFICATION_CONTRACTOR_LEAD = 'contractor_lead';

    public const QUALIFICATION_CONTRACTOR_HELPER = 'contractor_helper';

    /**
     * Permission suffix for job scheduling (technician assignees); stored per org as "{level}.job.do" (e.g. contractor.job.do).
     */
    public const JOB_DO_PERMISSION = 'job.do';

    public const QUALIFICATION_OPTIONS = [
        self::LEVEL_CONTRACTOR => [
            self::QUALIFICATION_CONTRACTOR_LEAD,
            self::QUALIFICATION_CONTRACTOR_HELPER,
        ],
        self::LEVEL_CLIENT => [
        ],
    ];

    /**
     * @return array<string, string> value => translated label for assoc selects (e.g. SelectDropdown dataType="assoc")
     */
    public static function qualificationOptionsForLevel(string $level): array
    {
        $keys = self::QUALIFICATION_OPTIONS[$level] ?? [];
        $result = [];
        foreach ($keys as $key) {
            $result[$key] = __('common.qualifications.'.$key);
        }

        return $result;
    }

    public static function classForSlug(string $slug): string
    {
        return match ($slug) {
            self::LEVEL_CONTRACTOR => Contractor::class,
            self::LEVEL_CLIENT => Client::class,
            default => throw new \InvalidArgumentException('Invalid role slug: '.$slug),
        };
    }

    public static function slugForClass(string $class): string
    {
        return match ($class) {
            Contractor::class => self::LEVEL_CONTRACTOR,
            Client::class => self::LEVEL_CLIENT,
            default => throw new \InvalidArgumentException('Invalid class: '.$class),
        };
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
                    $translationKey = self::PERMISSION_STRINGS[$slug] ?? null;
                    $result[$lvl][$slug] = $translationKey ? __($translationKey) : $slug;
                }
            }

            return $result;
        }

        $slugs = self::PERMISSIONS[$level] ?? [];
        $result = [];
        foreach ($slugs as $slug) {
            $translationKey = self::PERMISSION_STRINGS[$slug] ?? null;
            $result[$slug] = $translationKey ? __($translationKey) : $slug;
        }

        return $result;
    }

    public function availableSuperPermissions(): array
    {
        return [

            // User Management
            'user.view' => __('permissions.user.view'),
            'user.edit' => __('permissions.user.edit'),
            'user.invite' => __('permissions.user.invite'),

            // System Administration
            'system.settings' => __('permissions.system.settings'),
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
