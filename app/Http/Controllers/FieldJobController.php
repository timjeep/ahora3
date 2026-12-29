<?php

namespace App\Http\Controllers;

use App\FieldJobTaskStatus;
use App\Http\Controllers\Concerns\RequiresOrganization;
use App\Http\Requests\CompleteFieldJobTaskRequest;
use App\Http\Requests\PhotoUploadRequest;
use App\Http\Requests\RevertPhotoVersionRequest;
use App\Http\Requests\SaveAnswersRequest;
use App\Http\Requests\SaveFieldJobRequest;
use App\Http\Requests\SaveJobAnswerRequest;
use App\Http\Requests\SavePhotoVersionRequest;
use App\Http\Requests\StartPhotoVersionRequest;
use App\Jobs\GenerateFieldJobReports;
use App\Jobs\GenerateFieldJobTaskReport;
use App\Models\Answer;
use App\Models\Client;
use App\Models\Contractor;
use App\Models\FieldJob;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Media;
use App\Models\MediaVersion;
use App\Models\ReportFormat;
use App\Models\TaskTemplate;
use App\Models\User;
use App\Services\FieldJobNotifier;
use App\Services\FormSectionInstances;
use App\Services\JobReportBuilder;
use App\Services\JobReportPdf;
use App\Services\ReportMediaLinks;
use App\Support\FormDefinition;
use App\Support\ReportChromeValues;
use App\Support\ReportFormatDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FieldJobController extends Controller
{
    use RequiresOrganization;

    public function __construct(
        private FormSectionInstances $sections,
        private JobReportBuilder $reports,
        private JobReportPdf $pdf,
        private FieldJobNotifier $jobNotifier,
        private ReportMediaLinks $reportLinks,
    ) {}

    public function jobList(Request $request): Response
    {
        $request->user()->checkPermission('job.view');

        return Inertia::render('job/List', [
            'mine' => false,
        ]);
    }

    public function jobMine(Request $request): Response
    {
        $request->user()->checkPermission('job.do');

        return Inertia::render('job/List', [
            'mine' => true,
        ]);
    }

    public function jobData(Request $request): JsonResponse
    {
        $mine = $request->boolean('mine');
        $request->user()->checkPermission($mine ? 'job.do' : 'job.view');

        $query = $this->visibleJobs()->with(['site:id,name', 'client:id,name']);

        if ($mine) {
            $query->whereHas('assignees', fn ($assignees) => $assignees->where('users.id', $request->user()->id));
        }

        $total = (clone $query)->count();

        if ($request->filled('name')) {
            $search = '%'.$request->string('name').'%';
            $query->where(function ($query) use ($search): void {
                $query->where('field_jobs.name', 'like', $search)
                    ->orWhereHas('site', fn ($site) => $site->where('name', 'like', $search));
            });
        }

        $from = $this->dateFilter($request->input('from'));
        $to = $this->dateFilter($request->input('to'));
        if ($from) {
            $query->where(function ($query) use ($from): void {
                $query->whereDate('field_jobs.assigned_on', '>=', $from)
                    ->orWhere(function ($query) use ($from): void {
                        $query->whereNull('field_jobs.assigned_on')
                            ->whereDate('field_jobs.created_at', '>=', $from);
                    });
            });
        }
        if ($to) {
            $query->where(function ($query) use ($to): void {
                $query->whereDate('field_jobs.assigned_on', '<=', $to)
                    ->orWhere(function ($query) use ($to): void {
                        $query->whereNull('field_jobs.assigned_on')
                            ->whereDate('field_jobs.created_at', '<=', $to);
                    });
            });
        }

        $filtered = (clone $query)->count();

        $sortBy = in_array($request->input('sortBy'), ['name', 'status', 'report_status', 'created_at'], true)
            ? $request->input('sortBy')
            : 'name';
        $request->merge([
            'sortBy' => 'field_jobs.'.$sortBy,
            'sortOrder' => $request->input('sortOrder') === 'desc' ? 'desc' : 'asc',
            'page' => $request->boolean('calendar') ? null : $request->input('page'),
            'perPage' => $request->boolean('calendar') ? 500 : $request->input('perPage'),
        ]);
        $this->orderBy($query, $request);

        $data = $query->get()->each(function (FieldJob $job): void {
            $job->setAttribute('job_date', $job->assigned_on?->toDateString() ?? $job->created_at?->toDateString());
        });

        return response()->json([
            'data' => $data,
            'pagination' => $this->paginate($query, $request, $total, $filtered),
        ]);
    }

    public function jobNew(Request $request): Response
    {
        $request->user()->checkPermission('job.edit');
        $contractor = $this->contractor();

        return Inertia::render('job/Edit', [
            'job' => null,
            ...$this->jobFormOptions($contractor),
        ]);
    }

    public function jobCreate(SaveFieldJobRequest $request): RedirectResponse
    {
        $contractor = $this->contractor();
        $taskIds = $request->validated('task_template_ids');
        if ($error = $this->unpublishedTaskError($taskIds)) {
            return back()->withErrors(['task_template_ids' => $error]);
        }

        $assignees = $request->validated('assignee_ids') ?? [];
        $status = $request->validated('status') ?: FieldJob::STATUS_CREATED;

        $job = $contractor->fieldJobs()->create([
            'name' => $request->validated('name'),
            'assigned_on' => $request->validated('assigned_on'),
            'po_number' => $request->validated('po_number'),
            'scope' => $request->validated('scope'),
            'notes' => $request->validated('notes'),
            'site_id' => $request->validated('site_id'),
            'client_id' => $request->validated('client_id'),
            'vehicle_id' => $request->validated('vehicle_id'),
            'task_template_id' => $taskIds[0],
            'form_version_id' => TaskTemplate::query()->with('form')->findOrFail($taskIds[0])->form->published_version_id,
            'status' => $status,
        ]);

        $this->syncTasks($job, $taskIds);
        $job->assignees()->sync($assignees);
        $this->linkClientToSite($job);
        $this->jobNotifier->assigned($job, $assignees, $request->user());
        if ($job->status === FieldJob::STATUS_IN_PROGRESS) {
            $this->jobNotifier->started($job, $request->user());
        }

        return redirect()->route('job.edit', $job)->with('success', 'Job created.');
    }

    public function jobEdit(Request $request, FieldJob $job): Response
    {
        $request->user()->checkPermission('job.view');
        $this->assertVisible($job);
        $job->load(['assignees:id,name', 'taskTemplates:id,name']);
        $contractor = $job->contractor;

        return Inertia::render('job/Edit', [
            'job' => $job,
            ...$this->jobFormOptions($contractor, $job),
            'canEdit' => $request->user()->currentRoleable instanceof Contractor && $request->user()->hasPermission('job.edit'),
            'canFill' => $this->canFill($request->user(), $job),
        ]);
    }

    public function jobUpdate(SaveFieldJobRequest $request, FieldJob $job): RedirectResponse
    {
        $this->assertOwnedByContractor($job);
        $taskIds = $request->validated('task_template_ids');
        if ($error = $this->unpublishedTaskError($taskIds, $job)) {
            return back()->withErrors(['task_template_ids' => $error]);
        }

        $assignees = $request->validated('assignee_ids') ?? [];
        $status = $request->validated('status') ?: $job->status;
        $previousAssignees = $job->assignees()->pluck('users.id')->all();
        $previousStatus = $job->status;

        $job->update([
            'name' => $request->validated('name'),
            'assigned_on' => $request->validated('assigned_on'),
            'po_number' => $request->validated('po_number'),
            'scope' => $request->validated('scope'),
            'notes' => $request->validated('notes'),
            'site_id' => $request->validated('site_id'),
            'client_id' => $request->validated('client_id'),
            'vehicle_id' => $request->validated('vehicle_id'),
            'status' => $status,
        ]);
        $this->syncTasks($job, $taskIds);
        $job->assignees()->sync($assignees);
        $this->linkClientToSite($job);
        $this->jobNotifier->assigned($job, array_values(array_diff($assignees, $previousAssignees)), $request->user());
        $this->notifyStatusChange($job, $previousStatus, $status, $request->user());

        return redirect()->route('job.edit', $job)->with('success', 'Job saved.');
    }

    public function jobDelete(Request $request, FieldJob $job): RedirectResponse
    {
        $request->user()->checkPermission('job.edit');
        $this->assertOwnedByContractor($job);
        $job->delete();

        return redirect()->route('job.list')->with('success', 'Job deleted.');
    }

    public function jobWork(Request $request, FieldJob $job): Response
    {
        $this->assertVisible($job);
        if (! $this->canFill($request->user(), $job)) {
            abort(401);
        }

        $job->load(['site', 'client', 'taskTemplate', 'taskTemplates']);
        $site = $job->site;
        $latitude = $site?->location?->latitude;
        $longitude = $site?->location?->longitude;
        $siteLabel = trim(($site?->identifier ? $site->identifier.' ' : '').($site?->name ?? ''));
        $directionsUrl = null;
        if ($latitude !== null && $longitude !== null) {
            $directionsUrl = 'https://www.google.com/maps?daddr='.$latitude.','.$longitude;
        } elseif ($siteLabel !== '') {
            $directionsUrl = 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($siteLabel);
        }

        $tasks = $job->taskTemplates;
        if ($tasks->isEmpty() && $job->taskTemplate) {
            $tasks = collect([$job->taskTemplate]);
        }

        return Inertia::render('job/Work', [
            'job' => [
                'id' => $job->id,
                'name' => $job->name,
                'status' => $job->status,
                'assigned_on' => $job->assigned_on?->toDateString(),
                'po_number' => $job->po_number,
                'scope' => $job->scope,
                'notes' => $job->notes,
            ],
            'site' => $site ? [
                'id' => $site->id,
                'name' => $site->name,
                'identifier' => $site->identifier,
                'latitude' => $latitude,
                'longitude' => $longitude,
            ] : null,
            'client' => $job->client?->only(['id', 'name']),
            'tasks' => $tasks->map(fn (TaskTemplate $task): array => [
                'id' => $task->id,
                'name' => $task->name,
                'status' => $this->taskStatus($task)->value,
            ])->values(),
            'directionsUrl' => $directionsUrl,
        ]);
    }

    public function jobFill(Request $request, FieldJob $job): Response
    {
        $this->assertVisible($job);
        if (! $this->canFill($request->user(), $job)) {
            abort(401);
        }

        $job->load(['formVersion', 'taskTemplate', 'taskTemplates', 'site', 'answers']);
        $activeTask = $job->taskTemplates->firstWhere('id', $request->string('task')->toString())
            ?? $job->taskTemplates->first()
            ?? $job->taskTemplate;
        $version = $activeTask?->pivot?->form_version_id
            ? FormVersion::query()->find($activeTask->pivot->form_version_id)
            : $job->formVersion;

        if ($activeTask instanceof TaskTemplate) {
            $this->markTaskInProgress($job, $activeTask);
        }

        return Inertia::render('job/Fill', [
            'job' => $job->only(['id', 'name', 'status', 'report_status']),
            'tasks' => $job->taskTemplates->map(fn (TaskTemplate $task): array => [
                'id' => $task->id,
                'name' => $task->name,
            ])->values(),
            'activeTaskId' => $activeTask?->id,
            'units' => $request->user()->units ?: 'metric',
            'sections' => $this->sections->expand(
                $job->site,
                $version?->definition ?? ['sections' => []],
                $activeTask?->section_kinds ?? [],
            ),
            'answers' => $job->answers->map(fn (Answer $answer): array => [
                'block_id' => $answer->block_id,
                'section_kind' => $answer->section_kind,
                'equipment_type' => $answer->equipment_type,
                'equipment_id' => $answer->equipment_id,
                'value' => $answer->value,
            ])->values(),
            ...$this->fillPhotoState($job),
        ]);
    }

    public function jobAnswers(SaveAnswersRequest $request, FieldJob $job): RedirectResponse
    {
        if (! $this->canFill($request->user(), $job)) {
            abort(401);
        }

        $known = $this->knownBlocks($job);
        foreach ($request->validated('answers') as $row) {
            if (! isset($known[$row['block_id']])) {
                continue;
            }

            $this->storeAnswer($job, $row);
        }

        $this->markStarted($job);

        $parameters = ['job' => $job];
        if ($request->filled('task')) {
            $parameters['task'] = $request->string('task')->toString();
        }

        return redirect()->route('job.fill', $parameters)->with('success', 'Answers saved.');
    }

    public function jobAnswer(SaveJobAnswerRequest $request, FieldJob $job): JsonResponse
    {
        $this->assertVisible($job);
        if (! $this->canFill($request->user(), $job)) {
            abort(401);
        }

        $row = $request->validated();
        if (! isset($this->knownBlocks($job)[$row['block_id']])) {
            abort(422);
        }

        $answer = $this->storeAnswer($job, $row);
        $this->markStarted($job);

        return response()->json([
            'id' => $answer->id,
            'value' => $answer->value,
        ]);
    }

    public function jobPhotoUpload(PhotoUploadRequest $request, FieldJob $job): JsonResponse
    {
        $this->assertVisible($job);
        if (! $this->canFill($request->user(), $job)) {
            abort(401);
        }

        $row = $request->validated();
        $block = $this->knownBlocks($job)[$row['block_id']] ?? null;
        if (! is_array($block) || ! in_array($block['type'] ?? null, ['photos', 'photo', 'photo_set'], true)) {
            abort(422);
        }

        $answer = $this->storeAnswer($job, [
            ...$row,
            'value' => $this->existingAnswer($job, $row)?->value ?? ['media_ids' => []],
        ]);
        $ids = $this->answerMediaIds($answer);
        $max = $this->photoMax($block['config'] ?? []);
        $replace = $max === 1 && $ids !== [];
        if (! $replace && count($ids) >= $max) {
            abort(422);
        }

        $disk = (string) config('media.photo_disk');
        $mediaId = (string) Str::uuid();
        $path = Media::originalPath($mediaId);
        $media = new Media([
            'contractor_id' => $job->contractor_id,
            'answer_id' => $answer->id,
            'disk' => $disk,
            'path' => $path,
            'mime' => 'image/png',
            'original_name' => $row['original_name'] ?? 'original.png',
            'purpose' => Media::PURPOSE_PHOTO,
            'current_version' => 1,
        ]);
        $media->id = $mediaId;
        $media->save();
        $media->versions()->create([
            'version' => 1,
            'path' => $path,
            'created_by' => $request->user()->id,
            'status' => MediaVersion::STATUS_PENDING,
        ]);

        $upload = Storage::disk($disk)->temporaryUploadUrl(
            $path,
            now()->addMinutes(max(1, (int) config('media.temporary_url_minutes'))),
            ['ContentType' => 'image/png'],
        );
        $this->markStarted($job);
        $media->load('versions');

        return response()->json([
            'answer_id' => $answer->id,
            'media_id' => $media->id,
            'path' => $path,
            'url' => $upload['url'],
            'headers' => $this->uploadHeaders($upload['headers'] ?? []),
            'replace' => $replace,
            'preview_url' => $media->temporaryUrl(
                now()->addMinutes(max(1, (int) config('media.temporary_url_minutes'))),
                Media::SIZE_THUMB,
            ),
            'photo' => $this->fillPhotoPreview($job, $media),
        ]);
    }

    public function jobPhotoFile(Request $request, FieldJob $job, Media $media): StreamedResponse
    {
        $this->assertVisible($job);
        if (! $this->canFill($request->user(), $job)) {
            abort(401);
        }

        $media = $this->fillMedia($job, $media->id);
        $path = $media->originalPathForCurrent();
        $disk = Storage::disk($media->disk);
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, $media->original_name ?: 'original.png', [
            'Content-Type' => $media->mime ?: 'image/png',
        ]);
    }

    public function jobPhotoVersionStart(StartPhotoVersionRequest $request, FieldJob $job): JsonResponse
    {
        $this->assertVisible($job);
        if (! $this->canFill($request->user(), $job)) {
            abort(401);
        }

        $media = $this->fillMedia($job, $request->validated('media_id'));
        $next = ((int) $media->versions()->max('version')) + 1;
        $path = Media::originalPath($media->id, $next);
        $media->versions()->create([
            'version' => $next,
            'path' => $path,
            'created_by' => $request->user()->id,
            'status' => MediaVersion::STATUS_PENDING,
        ]);

        $upload = Storage::disk($media->disk)->temporaryUploadUrl(
            $path,
            now()->addMinutes(max(1, (int) config('media.temporary_url_minutes'))),
            ['ContentType' => 'image/png'],
        );

        return response()->json([
            'media_id' => $media->id,
            'version' => $next,
            'path' => $path,
            'url' => $upload['url'],
            'headers' => $this->uploadHeaders($upload['headers'] ?? []),
        ]);
    }

    public function jobPhotoVersionSave(SavePhotoVersionRequest $request, FieldJob $job): JsonResponse
    {
        $this->assertVisible($job);
        if (! $this->canFill($request->user(), $job)) {
            abort(401);
        }

        $row = $request->validated();
        $media = $this->fillMedia($job, $row['media_id']);
        $version = $media->versions()->where('version', $row['version'])->first();
        abort_unless($version instanceof MediaVersion, 404);
        abort_unless(Storage::disk($media->disk)->exists($version->path), 422);

        $version->forceFill([
            'edit' => $row['edit'] ?? null,
            'status' => MediaVersion::STATUS_PENDING,
            'thumb_path' => null,
            'report_path' => null,
            'full_path' => null,
        ])->save();
        $media->forceFill([
            'current_version' => $version->version,
            'path' => $version->path,
        ])->save();
        $media->load('versions');
        $this->markStarted($job);

        return response()->json([
            'photo' => $this->fillPhotoPreview($job, $media),
        ]);
    }

    public function jobPhotoVersionRevert(RevertPhotoVersionRequest $request, FieldJob $job): JsonResponse
    {
        $this->assertVisible($job);
        if (! $this->canFill($request->user(), $job)) {
            abort(401);
        }

        $row = $request->validated();
        $media = $this->fillMedia($job, $row['media_id']);
        $version = $media->versions()->where('version', $row['version'])->first();
        abort_unless($version instanceof MediaVersion, 404);
        abort_unless(Storage::disk($media->disk)->exists($version->path), 422);

        $media->forceFill([
            'current_version' => $version->version,
            'path' => $version->path,
        ])->save();
        $media->load('versions');

        return response()->json([
            'photo' => $this->fillPhotoPreview($job, $media),
        ]);
    }

    public function jobStatus(Request $request, FieldJob $job): RedirectResponse
    {
        $status = $request->validate([
            'status' => ['required', 'in:'.implode(',', FieldJob::STATUSES)],
        ])['status'];

        $user = $request->user();
        if ($user->hasPermission('job.edit') && $user->currentRoleable instanceof Contractor) {
            $this->assertOwnedByContractor($job);
        } elseif ($this->canFill($user, $job) && $status === FieldJob::STATUS_IN_PROGRESS) {
            $this->assertVisible($job);
        } else {
            abort(401);
        }

        $previousStatus = $job->status;
        $job->status = $status;
        $job->save();
        $this->notifyStatusChange($job, $previousStatus, $status, $user);

        return back()->with('success', 'Job status updated.');
    }

    public function jobReport(Request $request, FieldJob $job): Response
    {
        $user = $request->user();
        if (! $user->hasPermission('report.view') && ! $user->hasPermission('job_report.view') && ! $user->hasPermission('job.view')) {
            abort(401);
        }
        $this->assertVisible($job);
        $reports = $this->taskReports($job);
        $job->load(['site', 'client:id,name,logo', 'contractor:id,logo']);

        return Inertia::render('job/Report', [
            'job' => [
                ...$job->only([
                    'id', 'name', 'status', 'report_status', 'report_generated_at', 'po_number', 'scope', 'client',
                ]),
                'started_at' => $job->started_at?->toIso8601String(),
                'completed_at' => $job->completed_at?->toIso8601String(),
                'site' => $job->site ? [
                    'id' => $job->site->id,
                    'name' => $job->site->name,
                    'identifier' => $job->site->identifier,
                    'latitude' => $job->site->location?->latitude,
                    'longitude' => $job->site->location?->longitude,
                ] : null,
            ],
            'logos' => [
                'contractor' => $job->contractor?->logoUrl(),
                'client' => $job->client?->logoUrl(),
            ],
            'sections' => $reports[0]['sections'] ?? [],
            'reports' => $reports,
            'canApprove' => $this->canApprove($user, $job),
            'canGenerate' => $this->canFill($user, $job) || ($user->hasPermission('job.edit') && $user->currentRoleable instanceof Contractor),
            'hasPdf' => $this->pdf->jobHasPdf($job),
        ]);
    }

    public function jobGenerate(Request $request, FieldJob $job): RedirectResponse
    {
        $user = $request->user();
        if (! $this->canFill($user, $job) && ! ($user->hasPermission('job.edit') && $user->currentRoleable instanceof Contractor)) {
            abort(401);
        }
        $this->assertVisible($job);

        return $this->queueReport($job, 'Report generated.');
    }

    public function jobComplete(CompleteFieldJobTaskRequest $request, FieldJob $job): RedirectResponse
    {
        $user = $request->user();
        $this->assertVisible($job);
        if (! $this->canFill($user, $job)) {
            abort(401);
        }

        $taskId = $request->validated('task');
        $job->taskTemplates()->updateExistingPivot($taskId, [
            'status' => FieldJobTaskStatus::Completed->value,
        ]);

        $this->pinReportFormats($job);
        $this->reportLinks->issue($job);
        $job->load('taskTemplates');
        if (! $this->pdf->downloadMedia($job, $taskId) instanceof Media) {
            GenerateFieldJobTaskReport::dispatch($job, $taskId);

            return redirect()->route('job.work', $job)->with('success', 'Task completed. The report PDF is being created.');
        }

        return redirect()->route('job.work', $job)->with('success', 'Task completed.');
    }

    public function jobReportPdf(Request $request, FieldJob $job, JobReportPdf $pdf): StreamedResponse
    {
        $user = $request->user();
        if (! $user->hasPermission('report.view') && ! $user->hasPermission('job_report.view') && ! $user->hasPermission('job.view')) {
            abort(401);
        }
        $this->assertVisible($job);

        $media = $pdf->downloadMedia($job, $request->string('task')->toString() ?: null);
        abort_unless($media instanceof Media, 404);

        $disk = Storage::disk($media->disk);
        abort_unless($disk->exists($media->path), 404);

        return $disk->response($media->path, $media->original_name, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$media->original_name.'"',
        ]);
    }

    public function jobApprove(Request $request, FieldJob $job): RedirectResponse
    {
        return $this->decide($request, $job, FieldJob::REPORT_APPROVED, 'Report approved.');
    }

    public function jobRefuse(Request $request, FieldJob $job): RedirectResponse
    {
        return $this->decide($request, $job, FieldJob::REPORT_REFUSED, 'Report refused.');
    }

    private function decide(Request $request, FieldJob $job, string $status, string $message): RedirectResponse
    {
        $this->assertVisible($job);

        if (! $this->canApprove($request->user(), $job)) {
            abort(401);
        }
        if ($job->report_status !== FieldJob::REPORT_GENERATED && $job->report_status !== FieldJob::REPORT_REFUSED) {
            return back()->withErrors(['report' => 'Generate the report before approving it.']);
        }

        $job->report_status = $status;
        $job->save();

        if ($status === FieldJob::REPORT_APPROVED) {
            $this->jobNotifier->reportApproved($job, $request->user());
        } else {
            $this->jobNotifier->reportRefused($job, $request->user());
        }

        return redirect()->route('job.report', $job)->with('success', $message);
    }

    private function dateFilter(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        return $value;
    }

    private function visibleJobs()
    {
        $roleable = $this->organization();

        if ($roleable instanceof Contractor) {
            return $roleable->fieldJobs();
        }

        return $roleable->fieldJobs();
    }

    private function assertVisible(FieldJob $job): void
    {
        $roleable = $this->organization();
        $visible = $roleable instanceof Contractor
            ? $job->contractor_id === $roleable->id
            : $roleable->fieldJobs()->whereKey($job->id)->exists();

        if (! $visible) {
            abort(404);
        }
    }

    private function assertOwnedByContractor(FieldJob $job): void
    {
        if ($job->contractor_id !== $this->contractor()->id) {
            abort(404);
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function knownBlocks(FieldJob $job): array
    {
        $job->loadMissing('taskTemplates');
        $known = FormDefinition::blocksById($job->formVersion?->definition ?? []);
        foreach ($job->taskTemplates as $task) {
            if (! $task->pivot?->form_version_id) {
                continue;
            }
            $definition = FormVersion::query()->find($task->pivot->form_version_id)?->definition;
            if (is_array($definition)) {
                $known += FormDefinition::blocksById($definition);
            }
        }

        return $known;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function storeAnswer(FieldJob $job, array $row): Answer
    {
        $previousIds = $this->answerMediaIds($this->existingAnswer($job, $row) ?? new Answer);
        $answer = Answer::query()->updateOrCreate(
            [
                'field_job_id' => $job->id,
                'block_id' => $row['block_id'],
                'equipment_type' => $row['equipment_type'] ?? null,
                'equipment_id' => $row['equipment_id'] ?? null,
            ],
            [
                'section_kind' => $row['section_kind'],
                'value' => $row['value'] ?? null,
            ],
        );
        $this->syncAnswerMedia($job, $answer, $previousIds);

        return $answer;
    }

    /**
     * @param  list<string>  $previousIds
     */
    private function syncAnswerMedia(FieldJob $job, Answer $answer, array $previousIds): void
    {
        $value = $answer->value ?? [];
        if (! array_key_exists('media_ids', $value) && ! array_key_exists('media_id', $value)) {
            return;
        }

        $ids = $this->answerMediaIds($answer);
        Media::withTrashed()
            ->where('contractor_id', $job->contractor_id)
            ->whereIn('id', $ids)
            ->get()
            ->each(fn (Media $media) => $media->attachTo($answer));

        $removed = array_values(array_diff($previousIds, $ids));
        if ($removed === []) {
            return;
        }

        Media::query()
            ->where('contractor_id', $job->contractor_id)
            ->whereIn('id', $removed)
            ->get()
            ->each(fn (Media $media) => $media->delete());
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function existingAnswer(FieldJob $job, array $row): ?Answer
    {
        return Answer::query()
            ->where('field_job_id', $job->id)
            ->where('block_id', $row['block_id'])
            ->where('equipment_type', $row['equipment_type'] ?? null)
            ->where('equipment_id', $row['equipment_id'] ?? null)
            ->first();
    }

    private function markTaskInProgress(FieldJob $job, TaskTemplate $task): void
    {
        if (! $job->taskTemplates->contains('id', $task->id)) {
            return;
        }

        if ($this->taskStatus($task) === FieldJobTaskStatus::InProgress) {
            return;
        }

        $job->taskTemplates()->updateExistingPivot($task->id, [
            'status' => FieldJobTaskStatus::InProgress->value,
        ]);
        $task->pivot->status = FieldJobTaskStatus::InProgress;
    }

    private function taskStatus(TaskTemplate $task): FieldJobTaskStatus
    {
        $status = $task->pivot?->status;

        if ($status instanceof FieldJobTaskStatus) {
            return $status;
        }

        return FieldJobTaskStatus::tryFrom((string) $status) ?? FieldJobTaskStatus::NotStarted;
    }

    private function markStarted(FieldJob $job): void
    {
        $changed = false;
        $started = false;
        if ($job->started_at === null) {
            $job->started_at = now();
            $changed = true;
        }
        if ($job->status === FieldJob::STATUS_CREATED) {
            $job->status = FieldJob::STATUS_IN_PROGRESS;
            $changed = true;
            $started = true;
        }
        if ($changed) {
            $job->save();
        }
        if ($started) {
            $this->jobNotifier->started($job, request()->user());
        }
    }

    private function notifyStatusChange(FieldJob $job, string $previousStatus, string $status, ?User $actor): void
    {
        if ($previousStatus === $status) {
            return;
        }

        if ($status === FieldJob::STATUS_IN_PROGRESS) {
            $this->jobNotifier->started($job, $actor);
        }

        if ($status === FieldJob::STATUS_COMPLETED) {
            $this->jobNotifier->completed($job, $actor);
        }

        if ($status === FieldJob::STATUS_CANCELLED) {
            $this->jobNotifier->cancelled($job, $actor);
        }
    }

    private function queueReport(FieldJob $job, string $message): RedirectResponse
    {
        $this->pinReportFormats($job);
        $this->reportLinks->issue($job);

        $previousStatus = $job->status;
        $job->report_status = FieldJob::REPORT_GENERATED;
        $job->report_generated_at = now();
        if ($job->completed_at === null) {
            $job->completed_at = now();
        }
        if ($job->status !== FieldJob::STATUS_CANCELLED) {
            $job->status = FieldJob::STATUS_COMPLETED;
        }
        $job->save();

        GenerateFieldJobReports::dispatch($job);

        if ($previousStatus !== FieldJob::STATUS_COMPLETED) {
            $this->jobNotifier->completed($job, request()->user());
        }
        $this->jobNotifier->reportReady($job, request()->user());

        return redirect()->route('job.report', $job)->with('success', $message);
    }

    /**
     * @return array{photos: array<string, array<string, mixed>>, deletedPhotos: array<string, list<string>>}
     */
    private function fillPhotoState(FieldJob $job): array
    {
        $answers = $job->answers;
        $activeIds = $answers
            ->flatMap(fn (Answer $answer): array => $this->answerMediaIds($answer))
            ->unique()
            ->values();
        $expiration = now()->addMinutes(max(1, (int) config('media.temporary_url_minutes')));
        $photos = [];

        if ($activeIds->isNotEmpty()) {
            Media::query()
                ->with('versions')
                ->where('contractor_id', $job->contractor_id)
                ->whereIn('id', $activeIds)
                ->get()
                ->filter(fn (Media $media): bool => $media->previewExists())
                ->each(function (Media $media) use (&$photos, $job): void {
                    $photos[$media->id] = $this->fillPhotoPreview($job, $media);
                });
        }

        $deleted = [];
        if ($answers->isNotEmpty()) {
            $answersById = $answers->keyBy('id');
            Media::onlyTrashed()
                ->with('versions')
                ->where('contractor_id', $job->contractor_id)
                ->whereIn('answer_id', $answers->pluck('id'))
                ->orderByDesc('deleted_at')
                ->get()
                ->each(function (Media $media) use (&$photos, &$deleted, $answersById, $activeIds, $expiration): void {
                    if ($activeIds->contains($media->id) || ! $media->previewExists()) {
                        return;
                    }

                    $answer = $answersById->get($media->answer_id);
                    if (! $answer instanceof Answer) {
                        return;
                    }

                    $deleted[$this->answerStorageKey($answer)][] = $media->id;
                    $photos[$media->id] = $media->fillPreview($expiration);
                });
        }

        return [
            'photos' => $photos,
            'deletedPhotos' => $deleted,
        ];
    }

    private function answerStorageKey(Answer $answer): string
    {
        return $answer->block_id.'|'.($answer->equipment_type ?? '').'|'.($answer->equipment_id ?? '');
    }

    /**
     * @return array<string, mixed>
     */
    private function fillPhotoPreview(FieldJob $job, Media $media): array
    {
        $expiration = now()->addMinutes(max(1, (int) config('media.temporary_url_minutes')));

        return [
            ...$media->fillPreview($expiration),
            'edit_url' => route('job.photo-file', ['job' => $job, 'media' => $media]).'?v='.$media->current_version,
        ];
    }

    private function fillMedia(FieldJob $job, string $mediaId): Media
    {
        $media = Media::query()
            ->with(['versions', 'answer'])
            ->where('contractor_id', $job->contractor_id)
            ->whereKey($mediaId)
            ->first();
        abort_unless($media instanceof Media, 404);

        $answer = $media->answer;
        abort_unless($answer instanceof Answer && $answer->field_job_id === $job->id, 404);

        return $media;
    }

    /**
     * @return list<string>
     */
    private function answerMediaIds(Answer $answer): array
    {
        $value = $answer->value ?? [];
        $ids = [];
        if (! empty($value['media_id']) && is_string($value['media_id'])) {
            $ids[] = $value['media_id'];
        }
        foreach ($value['media_ids'] ?? [] as $id) {
            if (is_string($id) && $id !== '') {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function photoMax(array $config): int
    {
        $max = $config['max'] ?? 1;
        $max = is_numeric($max) ? (int) $max : 1;

        return max(1, $max);
    }

    /**
     * @param  array<string, mixed>  $headers
     * @return array<string, string>
     */
    private function uploadHeaders(array $headers): array
    {
        $normalized = [];
        foreach ($headers as $name => $value) {
            if (strcasecmp((string) $name, 'Host') === 0) {
                continue;
            }
            $normalized[(string) $name] = is_array($value) ? implode(', ', $value) : (string) $value;
        }

        return $normalized;
    }

    private function canFill(User $user, FieldJob $job): bool
    {
        if (! $user->hasPermission('job.do') && ! $user->hasPermission('job.edit')) {
            return false;
        }

        if ($user->currentRoleable instanceof Client) {
            return false;
        }

        if ($user->hasPermission('job.edit')) {
            return true;
        }

        return $job->assignees()->whereKey($user->id)->exists();
    }

    private function canApprove(User $user, FieldJob $job): bool
    {
        if ($job->report_status === null) {
            return false;
        }

        if ($user->currentRoleable instanceof Contractor) {
            return $user->hasPermission('job.edit') && $job->contractor_id === $user->current_roleable_id;
        }

        if ($user->currentRoleable instanceof Client) {
            return $user->hasPermission('report.view') || $user->hasPermission('job_report.view');
        }

        return false;
    }

    /**
     * @return array{tasks: Collection, sites: Collection, clients: Collection, vehicles: Collection, crew: Collection, statuses: list<string>}
     */
    private function jobFormOptions(Contractor $contractor, ?FieldJob $job = null): array
    {
        $tasks = $contractor->taskTemplates()
            ->whereHas('form', fn ($query) => $query->where('status', Form::STATUS_PUBLISHED))
            ->orderBy('name')
            ->get(['task_templates.id', 'task_templates.name']);

        if ($job) {
            $tasks = $tasks
                ->merge($job->taskTemplates()->get(['task_templates.id', 'task_templates.name']))
                ->unique('id')
                ->sortBy('name')
                ->values();
        }

        return [
            'tasks' => $tasks,
            'sites' => $contractor->sites()->orderBy('name')->get(['id', 'name', 'identifier']),
            'clients' => $contractor->clients()->orderBy('name')->get(['clients.id', 'clients.name']),
            'vehicles' => $contractor->vehicles()->orderBy('name')->get(['id', 'name', 'licence']),
            'crew' => $this->crew($contractor),
            'statuses' => FieldJob::STATUSES,
        ];
    }

    /**
     * @param  list<string>  $taskIds
     */
    private function unpublishedTaskError(array $taskIds, ?FieldJob $job = null): ?string
    {
        $alreadyAttached = $job?->taskTemplates()->pluck('task_templates.id')->all() ?? [];
        $candidates = array_values(array_diff($taskIds, $alreadyAttached));

        if ($candidates === []) {
            return null;
        }

        $missing = TaskTemplate::query()
            ->with('form')
            ->whereIn('id', $candidates)
            ->get()
            ->contains(fn (TaskTemplate $template): bool => $template->form?->status !== Form::STATUS_PUBLISHED);

        return $missing ? 'Publish the task before using it on a job.' : null;
    }

    /**
     * @param  list<string>  $taskIds
     */
    private function syncTasks(FieldJob $job, array $taskIds): void
    {
        $templates = TaskTemplate::query()->with('form')->whereIn('id', $taskIds)->get()->keyBy('id');
        $existing = $job->taskTemplates()->get()->keyBy('id');
        $sync = [];

        foreach (array_values($taskIds) as $order => $taskId) {
            $template = $templates->get($taskId);
            $current = $existing->get($taskId);
            $sync[$taskId] = [
                'task_order' => $order,
                'form_version_id' => $current?->pivot?->form_version_id ?? $template->form->published_version_id,
                'placement' => $current?->pivot?->placement ?? $template->placement,
                'report_format_id' => $current?->pivot?->report_format_id,
                'report_format_definition' => $current?->pivot?->report_format_definition,
                'status' => $current?->pivot?->status instanceof FieldJobTaskStatus
                    ? $current->pivot->status->value
                    : ($current?->pivot?->status ?? FieldJobTaskStatus::NotStarted->value),
            ];
        }

        $job->taskTemplates()->sync($sync);
        $job->forceFill([
            'task_template_id' => $taskIds[0],
            'form_version_id' => $sync[$taskIds[0]]['form_version_id'],
        ])->save();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function taskReports(FieldJob $job): array
    {
        $job->loadMissing(['taskTemplates.reportFormat', 'client.reportFormat', 'site', 'answers', 'formVersion', 'taskTemplate']);

        if ($job->taskTemplates->isEmpty()) {
            $format = ReportFormatDefinition::blank();
            $sections = $this->reports->present($job, reportToken: $job->report_link_token);

            return [[
                'id' => $job->task_template_id,
                'name' => $job->taskTemplate?->name ?? $job->name,
                'format' => $format,
                'chrome' => ReportChromeValues::forJob($job, $format['cover_title'] ?: ($job->taskTemplate?->name ?? $job->name), task: $job->taskTemplate, coverTitle: (string) ($format['cover_title'] ?? '')),
                'pdf_url' => $this->pdf->pdfUrl($job),
                'cover_photo' => $this->coverPhotoUrl($format, $sections),
                'sections' => $sections,
            ]];
        }

        return $job->taskTemplates->map(function (TaskTemplate $task) use ($job): array {
            $pinned = $task->pivot->report_format_definition;
            $format = is_array($pinned) && $pinned !== []
                ? ReportFormatDefinition::normalize($pinned)
                : ($this->resolvedFormat($job, $task)?->chrome() ?? ReportFormatDefinition::blank());
            $sections = $this->reports->present($job, $task, $task->pivot->placement, $job->client?->units, $task->pivot->report_link_token);

            return [
                'id' => $task->id,
                'name' => $task->name,
                'format' => $format,
                'chrome' => ReportChromeValues::forJob($job, ($format['cover_title'] ?? '') ?: $task->name, task: $task, coverTitle: (string) ($format['cover_title'] ?? '')),
                'pdf_url' => $this->pdf->pdfUrl($job, $task->id),
                'cover_photo' => $this->coverPhotoUrl($format, $sections),
                'sections' => $sections,
            ];
        })->all();
    }

    private function pinReportFormats(FieldJob $job): void
    {
        $this->pdf->refreshFormats($job);
    }

    private function resolvedFormat(FieldJob $job, TaskTemplate $task): ?ReportFormat
    {
        if ($task->report_format_id) {
            return $task->reportFormat;
        }

        return $job->client?->reportFormat;
    }

    /**
     * @param  array<string, mixed>  $format
     * @param  list<array<string, mixed>>  $sections
     */
    private function coverPhotoUrl(array $format, array $sections): ?string
    {
        $photo = $this->reports->coverPhotoForFormat($format, $sections);
        if (! is_array($photo) || ! is_string($photo['id'] ?? null) || $photo['id'] === '') {
            return is_string($photo['url'] ?? null) && $photo['url'] !== '' ? $photo['url'] : null;
        }

        $media = Media::query()->with('versions')->find($photo['id']);
        if ($media instanceof Media) {
            $coverPath = $media->sizePath(Media::SIZE_COVER);
            if (is_string($coverPath) && $media->fileExists($coverPath)) {
                return $media->temporaryUrl(
                    now()->addMinutes(max(1, (int) config('media.temporary_url_minutes'))),
                    Media::SIZE_COVER,
                );
            }
        }

        return is_string($photo['url'] ?? null) && $photo['url'] !== '' ? $photo['url'] : null;
    }

    private function crew(Contractor $contractor): Collection
    {
        return $contractor->users()->orderBy('name')->get(['users.id', 'users.name']);
    }

    private function linkClientToSite(FieldJob $job): void
    {
        if (! $job->client_id || ! $job->site_id) {
            return;
        }

        $job->site->clients()->syncWithoutDetaching([
            $job->client_id => ['owner' => 2],
        ]);
    }
}
