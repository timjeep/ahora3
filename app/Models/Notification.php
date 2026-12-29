<?php

namespace App\Models;

use App\Support\NotificationCatalog;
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

    const TYPE_CONNECTION_REQUEST = 'connection_request';

    const TYPE_CONNECTION_ACCEPTED = 'connection_accepted';

    const TYPE_JOB_ASSIGNED = 'job_assigned';

    const TYPE_JOB_STARTED = 'job_started';

    const TYPE_JOB_COMPLETED = 'job_completed';

    const TYPE_JOB_CANCELLED = 'job_cancelled';

    const TYPE_REPORT_CREATED = 'report_created';

    const TYPE_REPORT_READY = 'report_ready';

    const TYPE_REPORT_APPROVED = 'report_approved';

    const TYPE_REPORT_REFUSED = 'report_refused';

    const TYPE_INVITATION_ACCEPTED = 'invitation_accepted';

    const TYPE_ORGANIZATION_CREATED = 'organization_created';

    const TYPE_PROJECT_REQUESTED = 'project_requested';

    const TYPE_SURVEY_REQUESTED = 'survey_requested';

    const TYPE_SURVEY_QUOTE_READY = 'survey_quote_ready';

    const TYPE_SURVEY_QUOTE_ACCEPTED = 'survey_quote_accepted';

    const TYPE_SURVEY_ACCEPTED = 'survey_accepted';

    const TYPE_SURVEY_REJECTED = 'survey_rejected';

    const TYPE_SURVEY_PAID = 'survey_paid';

    const TYPE_SURVEY_COMPLETED = 'survey_completed';

    const PRIORITY_LOW = 'low';

    const PRIORITY_NORMAL = 'normal';

    const PRIORITY_HIGH = 'high';

    const PRIORITY_URGENT = 'urgent';

    /**
     * @return array<string, array<string, string>>
     */
    public static function notificationTypes(): array
    {
        $types = [];

        foreach (NotificationCatalog::definitions() as $level => $definitions) {
            $types[$level] = [];
            foreach (array_keys($definitions) as $type) {
                $types[$level][$type] = __('settings.notification_types.'.$type);
            }
        }

        return $types;
    }

    /**
     * @return array<string, string>
     */
    public static function getAvailableTypes(string $roleSlug): array
    {
        return self::notificationTypes()[$roleSlug] ?? [];
    }
}
