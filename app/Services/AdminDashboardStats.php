<?php

namespace App\Services;

use App\FieldJobTaskStatus;
use App\Jobs\GenerateFieldJobReports;
use App\Jobs\GenerateFieldJobTaskReport;
use App\Models\FieldJob;
use App\Models\FieldJobTask;
use App\Models\Media;
use App\Models\MediaVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminDashboardStats
{
    /**
     * @return array{
     *     jobs: array{total: int, created: int, in_progress: int, completed: int, cancelled: int, open: int},
     *     tasks: array{total: int, not_started: int, in_progress: int, completed: int},
     *     reports: array{
     *         generated: int,
     *         approved: int,
     *         refused: int,
     *         awaiting: int,
     *         generated_today: int,
     *         generated_last_7_days: int,
     *         last_generated_at: string|null,
     *         queued_job_reports: int,
     *         queued_task_reports: int,
     *         task_reports_ready: int,
     *         recent: list<array{id: string, name: string, report_status: string|null, report_generated_at: string|null}>
     *     },
     *     media: array{
     *         total: int,
     *         photos: int,
     *         reports: int,
     *         versions: int,
     *         versions_pending: int,
     *         versions_ready: int,
     *         versions_error: int,
     *         awaiting_resize: int,
     *         awaiting: list<array{id: string, media_id: string, original_name: string|null, version: int, status: string|null, created_at: string|null}>,
     *         recent_errors: list<array{id: string, media_id: string, original_name: string|null, version: int, updated_at: string|null}>
     *     },
     *     queue: array{
     *         pending: int,
     *         failed: int,
     *         recent_failures: list<array{uuid: string, name: string, queue: string, failed_at: string|null, error: string}>
     *     }
     * }
     */
    public function summarize(): array
    {
        return [
            'jobs' => $this->jobStats(),
            'tasks' => $this->taskStats(),
            'reports' => $this->reportStats(),
            'media' => $this->mediaStats(),
            'queue' => $this->queueStats(),
        ];
    }

    /**
     * @return array{total: int, created: int, in_progress: int, completed: int, cancelled: int, open: int}
     */
    private function jobStats(): array
    {
        $counts = $this->statusCounts(
            FieldJob::query()
                ->selectRaw('status, count(*) as aggregate')
                ->groupBy('status')
                ->pluck('aggregate', 'status')
                ->all(),
            FieldJob::STATUSES,
        );

        return [
            'total' => array_sum($counts),
            'created' => $counts[FieldJob::STATUS_CREATED],
            'in_progress' => $counts[FieldJob::STATUS_IN_PROGRESS],
            'completed' => $counts[FieldJob::STATUS_COMPLETED],
            'cancelled' => $counts[FieldJob::STATUS_CANCELLED],
            'open' => $counts[FieldJob::STATUS_CREATED] + $counts[FieldJob::STATUS_IN_PROGRESS],
        ];
    }

    /**
     * @return array{total: int, not_started: int, in_progress: int, completed: int}
     */
    private function taskStats(): array
    {
        $counts = $this->statusCounts(
            FieldJobTask::query()
                ->selectRaw('status, count(*) as aggregate')
                ->groupBy('status')
                ->pluck('aggregate', 'status')
                ->all(),
            [
                FieldJobTaskStatus::NotStarted->value,
                FieldJobTaskStatus::InProgress->value,
                FieldJobTaskStatus::Completed->value,
            ],
        );

        return [
            'total' => array_sum($counts),
            'not_started' => $counts[FieldJobTaskStatus::NotStarted->value],
            'in_progress' => $counts[FieldJobTaskStatus::InProgress->value],
            'completed' => $counts[FieldJobTaskStatus::Completed->value],
        ];
    }

    /**
     * @return array{
     *     generated: int,
     *     approved: int,
     *     refused: int,
     *     awaiting: int,
     *     generated_today: int,
     *     generated_last_7_days: int,
     *     last_generated_at: string|null,
     *     queued_job_reports: int,
     *     queued_task_reports: int,
     *     task_reports_ready: int,
     *     recent: list<array{id: string, name: string, report_status: string|null, report_generated_at: string|null}>
     * }
     */
    private function reportStats(): array
    {
        $reportCounts = $this->statusCounts(
            FieldJob::query()
                ->whereNotNull('report_status')
                ->selectRaw('report_status, count(*) as aggregate')
                ->groupBy('report_status')
                ->pluck('aggregate', 'report_status')
                ->all(),
            [
                FieldJob::REPORT_GENERATED,
                FieldJob::REPORT_APPROVED,
                FieldJob::REPORT_REFUSED,
            ],
        );

        $lastGeneratedAt = FieldJob::query()
            ->whereNotNull('report_generated_at')
            ->max('report_generated_at');

        return [
            'generated' => $reportCounts[FieldJob::REPORT_GENERATED],
            'approved' => $reportCounts[FieldJob::REPORT_APPROVED],
            'refused' => $reportCounts[FieldJob::REPORT_REFUSED],
            'awaiting' => FieldJob::query()
                ->where('status', FieldJob::STATUS_COMPLETED)
                ->whereNull('report_status')
                ->count(),
            'generated_today' => FieldJob::query()
                ->whereNotNull('report_generated_at')
                ->where('report_generated_at', '>=', now()->startOfDay())
                ->count(),
            'generated_last_7_days' => FieldJob::query()
                ->whereNotNull('report_generated_at')
                ->where('report_generated_at', '>=', now()->subDays(7))
                ->count(),
            'last_generated_at' => $lastGeneratedAt ? (string) $lastGeneratedAt : null,
            'queued_job_reports' => $this->queuedJobCount(GenerateFieldJobReports::class),
            'queued_task_reports' => $this->queuedJobCount(GenerateFieldJobTaskReport::class),
            'task_reports_ready' => FieldJobTask::query()->whereNotNull('report_media_id')->count(),
            'recent' => FieldJob::query()
                ->whereNotNull('report_generated_at')
                ->orderByDesc('report_generated_at')
                ->limit(5)
                ->get(['id', 'name', 'report_status', 'report_generated_at'])
                ->map(fn (FieldJob $job): array => [
                    'id' => $job->id,
                    'name' => $job->name,
                    'report_status' => $job->report_status,
                    'report_generated_at' => $job->report_generated_at?->toDateTimeString(),
                ])
                ->all(),
        ];
    }

    /**
     * @return array{
     *     total: int,
     *     photos: int,
     *     reports: int,
     *     versions: int,
     *     versions_pending: int,
     *     versions_ready: int,
     *     versions_error: int,
     *     awaiting_resize: int,
     *     awaiting: list<array{id: string, media_id: string, original_name: string|null, version: int, status: string|null, created_at: string|null}>,
     *     recent_errors: list<array{id: string, media_id: string, original_name: string|null, version: int, updated_at: string|null}>
     * }
     */
    private function mediaStats(): array
    {
        $purposeCounts = Media::query()
            ->selectRaw('purpose, count(*) as aggregate')
            ->groupBy('purpose')
            ->pluck('aggregate', 'purpose');

        $activeVersions = MediaVersion::query()->whereHas('media');

        $versionCounts = $this->statusCounts(
            (clone $activeVersions)
                ->selectRaw('status, count(*) as aggregate')
                ->groupBy('status')
                ->pluck('aggregate', 'status')
                ->all(),
            [
                MediaVersion::STATUS_PENDING,
                MediaVersion::STATUS_READY,
                MediaVersion::STATUS_ERROR,
            ],
        );

        $awaitingQuery = MediaVersion::query()
            ->whereHas('media')
            ->where(function ($query): void {
                $query->where('status', MediaVersion::STATUS_PENDING)
                    ->orWhereNull('thumb_path')
                    ->orWhereNull('report_path')
                    ->orWhereNull('full_path');
            });

        return [
            'total' => Media::query()->count(),
            'photos' => (int) ($purposeCounts[Media::PURPOSE_PHOTO] ?? 0),
            'reports' => (int) ($purposeCounts[Media::PURPOSE_REPORT] ?? 0),
            'versions' => (clone $activeVersions)->count(),
            'versions_pending' => $versionCounts[MediaVersion::STATUS_PENDING],
            'versions_ready' => $versionCounts[MediaVersion::STATUS_READY],
            'versions_error' => $versionCounts[MediaVersion::STATUS_ERROR],
            'awaiting_resize' => (clone $awaitingQuery)->count(),
            'awaiting' => (clone $awaitingQuery)
                ->with('media:id,original_name')
                ->orderBy('created_at')
                ->limit(10)
                ->get()
                ->map(fn (MediaVersion $version): array => [
                    'id' => $version->id,
                    'media_id' => $version->media_id,
                    'original_name' => $version->media?->original_name,
                    'version' => $version->version,
                    'status' => $version->status,
                    'created_at' => $version->created_at?->toDateTimeString(),
                ])
                ->all(),
            'recent_errors' => MediaVersion::query()
                ->with('media:id,original_name')
                ->whereHas('media')
                ->where('status', MediaVersion::STATUS_ERROR)
                ->orderByDesc('updated_at')
                ->limit(5)
                ->get()
                ->map(fn (MediaVersion $version): array => [
                    'id' => $version->id,
                    'media_id' => $version->media_id,
                    'original_name' => $version->media?->original_name,
                    'version' => $version->version,
                    'updated_at' => $version->updated_at?->toDateTimeString(),
                ])
                ->all(),
        ];
    }

    /**
     * @return array{
     *     pending: int,
     *     failed: int,
     *     recent_failures: list<array{uuid: string, name: string, queue: string, failed_at: string|null, error: string}>
     * }
     */
    private function queueStats(): array
    {
        return [
            'pending' => DB::table('jobs')->count(),
            'failed' => DB::table('failed_jobs')->count(),
            'recent_failures' => DB::table('failed_jobs')
                ->orderByDesc('failed_at')
                ->limit(5)
                ->get(['uuid', 'queue', 'payload', 'exception', 'failed_at'])
                ->map(fn (object $failed): array => [
                    'uuid' => (string) $failed->uuid,
                    'name' => $this->failedJobName((string) $failed->payload),
                    'queue' => (string) $failed->queue,
                    'failed_at' => $failed->failed_at ? (string) $failed->failed_at : null,
                    'error' => $this->failedJobError((string) $failed->exception),
                ])
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $counts
     * @param  list<string>  $statuses
     * @return array<string, int>
     */
    private function statusCounts(array $counts, array $statuses): array
    {
        $normalized = [];

        foreach ($statuses as $status) {
            $normalized[$status] = (int) ($counts[$status] ?? 0);
        }

        return $normalized;
    }

    private function queuedJobCount(string $jobClass): int
    {
        return DB::table('jobs')
            ->where('payload', 'like', '%'.class_basename($jobClass).'%')
            ->count();
    }

    private function failedJobName(string $payload): string
    {
        $decoded = json_decode($payload, true);
        $name = is_array($decoded)
            ? ($decoded['displayName'] ?? $decoded['job'] ?? null)
            : null;

        if (! is_string($name) || $name === '') {
            return 'Unknown job';
        }

        return class_basename($name);
    }

    private function failedJobError(string $exception): string
    {
        $firstLine = trim(Str::before($exception, "\n"));

        return Str::limit($firstLine !== '' ? $firstLine : 'No exception message', 180);
    }
}
