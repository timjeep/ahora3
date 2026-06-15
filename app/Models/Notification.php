<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'type',
        'title',
        'message',
        'data',
        'icon',
        'color',
        'priority',
    ];

    protected $casts = [
        'data' => 'array',
    ];

    // Notification types constants
    const TYPE_CONNECTION_REQUEST = 'connection_request';

    const TYPE_CONNECTION_ACCEPTED = 'connection_accepted';

    const TYPE_JOB_ASSIGNED = 'job_assigned';

    const TYPE_JOB_COMPLETED = 'job_completed';

    const TYPE_REPORT_CREATED = 'report_created';

    const TYPE_REPORT_READY = 'report_ready';

    const TYPE_PROJECT_REQUESTED = 'project_requested';

    const TYPE_SURVEY_REQUESTED = 'survey_requested';

    const TYPE_SURVEY_QUOTE_READY = 'survey_quote_ready';

    /** Client accepted the survey quote; surveyor should create project & survey. */
    const TYPE_SURVEY_QUOTE_ACCEPTED = 'survey_quote_accepted';

    const TYPE_SURVEY_ACCEPTED = 'survey_accepted';

    const TYPE_SURVEY_REJECTED = 'survey_rejected';

    const TYPE_SURVEY_PAID = 'survey_paid';

    const TYPE_SURVEY_COMPLETED = 'survey_completed';

    // Priority levels
    const PRIORITY_LOW = 'low';

    const PRIORITY_NORMAL = 'normal';

    const PRIORITY_HIGH = 'high';

    const PRIORITY_URGENT = 'urgent';

    public static function notificationTypes(): array
    {
        return [
            Role::LEVEL_ADMIN => [
                self::TYPE_CONNECTION_REQUEST => __('notification.types.connection_request'),
                self::TYPE_CONNECTION_ACCEPTED => __('notification.types.connection_accepted'),
                self::TYPE_JOB_ASSIGNED => __('notification.types.job_assigned'),
                self::TYPE_JOB_COMPLETED => __('notification.types.job_completed'),
            ],
            Role::LEVEL_CONTRACTOR => [
                self::TYPE_CONNECTION_REQUEST => __('notification.types.connection_request'),
                self::TYPE_CONNECTION_ACCEPTED => __('notification.types.connection_accepted'),
                self::TYPE_JOB_ASSIGNED => __('notification.types.job_assigned'),
                self::TYPE_JOB_COMPLETED => __('notification.types.job_completed'),
                self::TYPE_REPORT_CREATED => __('notification.types.report_created'),
            ],
            Role::LEVEL_CLIENT => [
                self::TYPE_CONNECTION_REQUEST => __('notification.types.connection_request'),
                self::TYPE_CONNECTION_ACCEPTED => __('notification.types.connection_accepted'),
                self::TYPE_JOB_COMPLETED => __('notification.types.job_completed'),
                self::TYPE_REPORT_READY => __('notification.types.report_ready'),
                self::TYPE_SURVEY_ACCEPTED => __('notification.types.survey_accepted'),
                self::TYPE_SURVEY_REJECTED => __('notification.types.survey_rejected'),
                self::TYPE_SURVEY_QUOTE_READY => __('notification.types.survey_quote_ready'),
                self::TYPE_SURVEY_COMPLETED => __('notification.types.survey_completed'),
            ],
        ];
    }

    public static function getAvailableTypes(string $roleSlug): array
    {
        return self::notificationTypes()[$roleSlug] ?? [];
    }
}
