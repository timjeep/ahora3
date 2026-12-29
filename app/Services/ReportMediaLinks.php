<?php

namespace App\Services;

use App\Models\FieldJob;
use App\Models\FieldJobTask;
use App\Models\Media;
use Illuminate\Support\Str;

class ReportMediaLinks
{
    public function __construct(private JobReportBuilder $reports) {}

    public function issue(FieldJob $job): void
    {
        $job->load('taskTemplates');

        if ($job->taskTemplates->isEmpty()) {
            $token = $this->token();
            $job->forceFill([
                'report_link_token' => $token,
                'report_link_token_hash' => $this->hash($token),
            ])->save();

            return;
        }

        $job->forceFill([
            'report_link_token' => null,
            'report_link_token_hash' => null,
        ])->save();

        foreach ($job->taskTemplates as $task) {
            $token = $this->token();
            $job->taskTemplates()->updateExistingPivot($task->id, [
                'report_link_token' => $token,
                'report_link_token_hash' => $this->hash($token),
            ]);
        }

        $job->unsetRelation('taskTemplates');
    }

    public function authorizes(Media $media, string $token): bool
    {
        if ($token === '') {
            return false;
        }

        $hash = $this->hash($token);
        $pivot = FieldJobTask::query()->where('report_link_token_hash', $hash)->first();

        if ($pivot !== null) {
            $job = FieldJob::query()->find($pivot->getAttribute('field_job_id'));
            if ($job === null || $media->contractor_id !== $job->contractor_id) {
                return false;
            }

            $task = $job->taskTemplates()->whereKey($pivot->getAttribute('task_template_id'))->first();
            if ($task === null) {
                return false;
            }

            return $this->reports->includesMedia($job, $media->id, $task, $task->pivot->placement);
        }

        $job = FieldJob::query()->where('report_link_token_hash', $hash)->first();
        if ($job === null || $media->contractor_id !== $job->contractor_id) {
            return false;
        }

        return $this->reports->includesMedia($job, $media->id);
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private function token(): string
    {
        return Str::random(64);
    }
}
