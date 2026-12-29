<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TaskTemplate extends Model
{
    use HasUuids, SoftDeletes;

    public $incrementing = false;

    public const TYPES = [
        'preventive' => 'Preventive',
        'corrective' => 'Corrective',
        'planned' => 'Planned',
        'vehicle' => 'Vehicle',
        'personal_safety' => 'Personal safety',
        'site_safety' => 'Site safety',
        'tools' => 'Tools',
    ];

    protected $fillable = [
        'contractor_id',
        'form_id',
        'name',
        'section_kinds',
        'task_type',
        'placement',
        'report_format_id',
    ];

    protected function casts(): array
    {
        return [
            'section_kinds' => 'array',
            'placement' => 'array',
        ];
    }

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Contractor::class);
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function reportFormat(): BelongsTo
    {
        return $this->belongsTo(ReportFormat::class);
    }

    public function fieldJobs(): HasMany
    {
        return $this->hasMany(FieldJob::class);
    }

    public function assignedJobs(): BelongsToMany
    {
        return $this->belongsToMany(FieldJob::class, 'field_job_task')
            ->using(FieldJobTask::class);
    }

    public function applyVersionToJobs(string $scope): void
    {
        if ($scope === 'new') {
            return;
        }

        $this->loadMissing('form');
        $jobs = $this->assignedJobs();
        if ($scope === 'open') {
            $jobs->whereIn('field_jobs.status', FieldJob::OPEN_STATUSES);
        }

        $jobIds = $jobs->pluck('field_jobs.id');
        foreach ($jobIds as $jobId) {
            $this->assignedJobs()->updateExistingPivot($jobId, [
                'form_version_id' => $this->form->published_version_id,
                'placement' => $this->placement,
            ]);
        }

        FieldJob::query()
            ->whereIn('id', $jobIds)
            ->where('task_template_id', $this->id)
            ->update(['form_version_id' => $this->form->published_version_id]);
    }
}
