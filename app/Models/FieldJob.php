<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FieldJob extends Model
{
    use HasUuids, SoftDeletes;

    public const STATUS_CREATED = 'created';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const REPORT_GENERATED = 'generated';

    public const REPORT_APPROVED = 'approved';

    public const REPORT_REFUSED = 'refused';

    public const STATUSES = [
        self::STATUS_CREATED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    public const OPEN_STATUSES = [
        self::STATUS_CREATED,
        self::STATUS_IN_PROGRESS,
    ];

    public const STATUS_LABELS = [
        self::STATUS_CREATED => 'Created',
        self::STATUS_IN_PROGRESS => 'In progress',
        self::STATUS_COMPLETED => 'Completed',
        self::STATUS_CANCELLED => 'Cancelled',
    ];

    public static function statusLabel(?string $status): string
    {
        return self::STATUS_LABELS[$status] ?? (string) $status;
    }

    public $incrementing = false;

    protected $fillable = [
        'contractor_id',
        'client_id',
        'site_id',
        'vehicle_id',
        'task_template_id',
        'form_version_id',
        'name',
        'assigned_on',
        'po_number',
        'scope',
        'notes',
        'status',
        'started_at',
        'completed_at',
        'report_status',
        'report_generated_at',
        'report_media_id',
    ];

    protected $hidden = [
        'report_link_token',
        'report_link_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'assigned_on' => 'date',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'report_generated_at' => 'datetime',
            'report_link_token' => 'encrypted',
        ];
    }

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Contractor::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function taskTemplate(): BelongsTo
    {
        return $this->belongsTo(TaskTemplate::class);
    }

    public function taskTemplates(): BelongsToMany
    {
        return $this->belongsToMany(TaskTemplate::class, 'field_job_task')
            ->using(FieldJobTask::class)
            ->withPivot(['form_version_id', 'task_order', 'status', 'placement', 'report_format_id', 'report_format_definition', 'report_link_token', 'report_link_token_hash', 'report_media_id'])
            ->orderByPivot('task_order');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function formVersion(): BelongsTo
    {
        return $this->belongsTo(FormVersion::class);
    }

    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'field_job_user');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    public function reportMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'report_media_id');
    }
}
