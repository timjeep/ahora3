<?php

use App\FieldJobTaskStatus;
use App\Jobs\GenerateFieldJobReports;
use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Media;
use App\Models\MediaVersion;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Support\FormDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('guests are redirected from the admin dashboard', function () {
    $this->get(route('admin.dashboard'))
        ->assertRedirect(route('login'));
});

test('non admins cannot view the admin dashboard', function () {
    [$user] = makeOrganizationUser();

    $this->actingAs($user)
        ->get(route('admin.dashboard'))
        ->assertUnauthorized();
});

test('super admins see job task media and report summaries', function () {
    [$manager, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR);
    $admin = User::factory()->create(['super_role' => User::SUPERADMIN]);

    $form = $contractor->forms()->create([
        'name' => 'Dashboard form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize(FormDefinition::blank()),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Inspect',
        'section_kinds' => ['site'],
    ]);
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'SITE-DASH',
        'name' => 'Dashboard tower',
    ]);

    $openJob = $contractor->fieldJobs()->create([
        'name' => 'Open visit',
        'client_id' => $client->id,
        'site_id' => $site->id,
        'task_template_id' => $task->id,
        'form_version_id' => $version->id,
        'status' => FieldJob::STATUS_IN_PROGRESS,
    ]);
    $openJob->taskTemplates()->attach($task->id, [
        'form_version_id' => $version->id,
        'task_order' => 0,
        'status' => FieldJobTaskStatus::InProgress->value,
    ]);

    $completedJob = $contractor->fieldJobs()->create([
        'name' => 'Completed visit',
        'client_id' => $client->id,
        'site_id' => $site->id,
        'task_template_id' => $task->id,
        'form_version_id' => $version->id,
        'status' => FieldJob::STATUS_COMPLETED,
        'report_status' => FieldJob::REPORT_GENERATED,
        'report_generated_at' => now(),
    ]);
    $taskReport = Media::query()->create([
        'contractor_id' => $contractor->id,
        'disk' => 'local',
        'path' => 'task-report.pdf',
        'mime' => 'application/pdf',
        'original_name' => 'inspect.pdf',
        'purpose' => Media::PURPOSE_REPORT,
    ]);
    $completedJob->taskTemplates()->attach($task->id, [
        'form_version_id' => $version->id,
        'task_order' => 0,
        'status' => FieldJobTaskStatus::Completed->value,
        'report_media_id' => $taskReport->id,
    ]);

    $awaitingJob = $contractor->fieldJobs()->create([
        'name' => 'Awaiting report',
        'client_id' => $client->id,
        'site_id' => $site->id,
        'task_template_id' => $task->id,
        'form_version_id' => $version->id,
        'status' => FieldJob::STATUS_COMPLETED,
    ]);
    $awaitingJob->taskTemplates()->attach($task->id, [
        'form_version_id' => $version->id,
        'task_order' => 0,
        'status' => FieldJobTaskStatus::NotStarted->value,
    ]);

    $photo = Media::query()->create([
        'contractor_id' => $contractor->id,
        'disk' => 'local',
        'path' => 'pending',
        'mime' => 'image/png',
        'original_name' => 'tower.png',
        'purpose' => Media::PURPOSE_PHOTO,
        'current_version' => 1,
    ]);
    $photo->versions()->create([
        'version' => 1,
        'path' => Media::originalPath($photo->id),
        'status' => MediaVersion::STATUS_PENDING,
    ]);

    $failedPhoto = Media::query()->create([
        'contractor_id' => $contractor->id,
        'disk' => 'local',
        'path' => 'failed',
        'mime' => 'image/png',
        'original_name' => 'broken.png',
        'purpose' => Media::PURPOSE_PHOTO,
        'current_version' => 1,
    ]);
    $failedPhoto->versions()->create([
        'version' => 1,
        'path' => Media::originalPath($failedPhoto->id),
        'status' => MediaVersion::STATUS_ERROR,
        'thumb_path' => 'thumb.jpg',
        'report_path' => 'report.jpg',
        'full_path' => 'full.jpg',
    ]);

    Media::query()->create([
        'contractor_id' => $contractor->id,
        'disk' => 'local',
        'path' => 'report.pdf',
        'mime' => 'application/pdf',
        'original_name' => 'visit.pdf',
        'purpose' => Media::PURPOSE_REPORT,
    ]);

    DB::table('jobs')->insert([
        'queue' => 'default',
        'payload' => json_encode([
            'displayName' => GenerateFieldJobReports::class,
            'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
        ]),
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => time(),
        'created_at' => time(),
    ]);

    DB::table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(),
        'connection' => 'database',
        'queue' => 'default',
        'payload' => json_encode([
            'displayName' => GenerateFieldJobReports::class,
        ]),
        'exception' => "RuntimeException: PDF generation failed\nstack trace",
        'failed_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/Dashboard')
            ->where('stats.jobs.total', 3)
            ->where('stats.jobs.open', 1)
            ->where('stats.jobs.in_progress', 1)
            ->where('stats.jobs.completed', 2)
            ->where('stats.tasks.total', 3)
            ->where('stats.tasks.not_started', 1)
            ->where('stats.tasks.in_progress', 1)
            ->where('stats.tasks.completed', 1)
            ->where('stats.reports.generated', 1)
            ->where('stats.reports.awaiting', 1)
            ->where('stats.reports.generated_today', 1)
            ->where('stats.reports.queued_job_reports', 1)
            ->where('stats.reports.task_reports_ready', 1)
            ->where('stats.reports.recent.0.name', 'Completed visit')
            ->where('stats.media.total', 4)
            ->where('stats.media.photos', 2)
            ->where('stats.media.reports', 2)
            ->where('stats.media.versions_pending', 1)
            ->where('stats.media.versions_error', 1)
            ->where('stats.media.awaiting_resize', 1)
            ->where('stats.media.awaiting.0.original_name', 'tower.png')
            ->where('stats.media.recent_errors.0.original_name', 'broken.png')
            ->where('stats.queue.pending', 1)
            ->where('stats.queue.failed', 1)
            ->where('stats.queue.recent_failures.0.name', 'GenerateFieldJobReports')
            ->where('stats.queue.recent_failures.0.error', 'RuntimeException: PDF generation failed'));

    expect($manager->isSuperAdmin())->toBeFalse();
});

test('deleted media versions are not counted as waiting to resize', function () {
    [, $contractor] = makeOrganizationUser();
    $admin = User::factory()->create(['super_role' => User::SUPERADMIN]);

    $photo = Media::query()->create([
        'contractor_id' => $contractor->id,
        'disk' => 'local',
        'path' => 'deleted.png',
        'mime' => 'image/png',
        'original_name' => 'removed.png',
        'purpose' => Media::PURPOSE_PHOTO,
        'current_version' => 1,
    ]);
    $photo->versions()->create([
        'version' => 1,
        'path' => Media::originalPath($photo->id),
        'status' => MediaVersion::STATUS_PENDING,
    ]);
    $photo->delete();

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/Dashboard')
            ->where('stats.media.total', 0)
            ->where('stats.media.versions', 0)
            ->where('stats.media.versions_pending', 0)
            ->where('stats.media.awaiting_resize', 0)
            ->where('stats.media.awaiting', []));
});
