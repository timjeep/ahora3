<?php

namespace App\Support;

use App\Models\Notification;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class NotificationCatalog
{
    /**
     * Notification types grouped by the user's current context.
     *
     * Eligibility is based on permissions, not role names, because contractor
     * and client roles are custom. An empty permission list means every member
     * of that organization can receive the type.
     *
     * @return array<string, array<string, array{permissions: list<string>}>>
     */
    public static function definitions(): array
    {
        return [
            Role::LEVEL_ADMIN => [
                Notification::TYPE_INVITATION_ACCEPTED => [
                    'permissions' => ['user.view', 'user.invite'],
                ],
                Notification::TYPE_ORGANIZATION_CREATED => [
                    'permissions' => ['contractor.view', 'client.view'],
                ],
            ],
            Role::LEVEL_CONTRACTOR => [
                Notification::TYPE_JOB_ASSIGNED => [
                    'permissions' => [],
                ],
                Notification::TYPE_JOB_STARTED => [
                    'permissions' => ['job.view', 'job.edit'],
                ],
                Notification::TYPE_JOB_COMPLETED => [
                    'permissions' => ['job.view', 'job.edit'],
                ],
                Notification::TYPE_JOB_CANCELLED => [
                    'permissions' => ['job.view', 'job.edit'],
                ],
                Notification::TYPE_REPORT_READY => [
                    'permissions' => ['report.view', 'job_report.view', 'job.edit'],
                ],
                Notification::TYPE_REPORT_APPROVED => [
                    'permissions' => ['job.edit', 'report.view', 'job_report.view'],
                ],
                Notification::TYPE_REPORT_REFUSED => [
                    'permissions' => ['job.edit', 'report.view', 'job_report.view'],
                ],
                Notification::TYPE_INVITATION_ACCEPTED => [
                    'permissions' => ['user.view', 'user.invite'],
                ],
            ],
            Role::LEVEL_CLIENT => [
                Notification::TYPE_JOB_STARTED => [
                    'permissions' => ['job.view'],
                ],
                Notification::TYPE_JOB_COMPLETED => [
                    'permissions' => ['job.view'],
                ],
                Notification::TYPE_REPORT_READY => [
                    'permissions' => ['report.view', 'job_report.view', 'job.view'],
                ],
                Notification::TYPE_INVITATION_ACCEPTED => [
                    'permissions' => ['user.view', 'user.invite'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, array{label: string, description: string}>
     */
    public static function availableFor(User $user): array
    {
        $level = $user->level();
        if (! $level) {
            return [];
        }

        $available = [];
        foreach (self::definitions()[$level] ?? [] as $type => $definition) {
            if (! self::userIsEligible($user, $type, $level)) {
                continue;
            }

            $available[$type] = [
                'label' => __('settings.notification_types.'.$type),
                'description' => __('settings.notification_type_descriptions.'.$type),
            ];
        }

        return $available;
    }

    public static function userIsEligible(User $user, string $type, string $level, ?Model $organization = null): bool
    {
        $definition = self::definitions()[$level][$type] ?? null;
        if ($definition === null) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        $permissions = $definition['permissions'];
        if ($permissions === []) {
            return true;
        }

        foreach ($permissions as $permission) {
            $allowed = $organization
                ? $user->hasPermissionFor($permission, $organization)
                : $user->hasPermission($permission);

            if ($allowed) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public static function typesForLevel(string $level): array
    {
        return array_keys(self::definitions()[$level] ?? []);
    }
}
