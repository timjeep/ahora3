<?php

use App\FieldJobTaskStatus;
use App\Jobs\GenerateFieldJobTaskReport;
use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Support\FormDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/**
 * @return array{0: User, 1: FieldJob, 2: string, 3: string}
 */
function taskStatusJob(): array
{
    [$manager, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view',
    ]);

    $form = $contractor->forms()->create([
        'name' => 'Task status form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize(FormDefinition::blank()),
    ]);
    $version = $form->publish();
    $climb = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Climb',
        'section_kinds' => ['site'],
    ]);
    $audit = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Audit',
        'section_kinds' => ['site'],
    ]);
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'SITE-STATUS',
        'name' => 'Status tower',
    ]);
    $job = $contractor->fieldJobs()->create([
        'name' => 'Status visit',
        'client_id' => $client->id,
        'site_id' => $site->id,
        'task_template_id' => $climb->id,
        'form_version_id' => $version->id,
        'status' => FieldJob::STATUS_CREATED,
    ]);
    $job->taskTemplates()->attach($climb->id, [
        'form_version_id' => $version->id,
        'task_order' => 0,
    ]);
    $job->taskTemplates()->attach($audit->id, [
        'form_version_id' => $version->id,
        'task_order' => 1,
    ]);
    $job->assignees()->attach($manager->id);

    return [$manager, $job, $climb->id, $audit->id];
}

function taskPivotStatus(FieldJob $job, string $taskId): ?string
{
    return DB::table('field_job_task')
        ->where('field_job_id', $job->id)
        ->where('task_template_id', $taskId)
        ->value('status');
}

test('new job tasks start as not started', function () {
    [, $job, $climbId, $auditId] = taskStatusJob();

    expect(taskPivotStatus($job, $climbId))->toBe(FieldJobTaskStatus::NotStarted->value)
        ->and(taskPivotStatus($job, $auditId))->toBe(FieldJobTaskStatus::NotStarted->value);

    $this->actingAs($job->assignees()->first());
    $this->get(route('job.work', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('tasks.0.status', FieldJobTaskStatus::NotStarted->value)
            ->where('tasks.1.status', FieldJobTaskStatus::NotStarted->value));
});

test('opening a task marks it in progress', function () {
    [$user, $job, $climbId, $auditId] = taskStatusJob();
    $this->actingAs($user);

    $this->get(route('job.fill', ['job' => $job, 'task' => $climbId]))->assertOk();

    expect(taskPivotStatus($job, $climbId))->toBe(FieldJobTaskStatus::InProgress->value)
        ->and(taskPivotStatus($job, $auditId))->toBe(FieldJobTaskStatus::NotStarted->value);
});

test('completing a task marks it completed and queues a unique report pdf', function () {
    Queue::fake();
    [$user, $job, $climbId] = taskStatusJob();
    $this->actingAs($user);

    $this->get(route('job.fill', ['job' => $job, 'task' => $climbId]))->assertOk();

    $this->post(route('job.complete', $job), ['task' => $climbId])
        ->assertRedirect(route('job.work', $job));

    expect(taskPivotStatus($job, $climbId))->toBe(FieldJobTaskStatus::Completed->value)
        ->and($job->fresh()->status)->toBe(FieldJob::STATUS_CREATED);

    Queue::assertPushed(GenerateFieldJobTaskReport::class, function (GenerateFieldJobTaskReport $queued) use ($job, $climbId): bool {
        return $queued->fieldJob->is($job) && $queued->taskTemplateId === $climbId;
    });
});

test('returning to a completed task marks it in progress again', function () {
    Queue::fake();
    [$user, $job, $climbId] = taskStatusJob();
    $this->actingAs($user);

    $this->post(route('job.complete', $job), ['task' => $climbId])
        ->assertRedirect(route('job.work', $job));

    $this->get(route('job.fill', ['job' => $job, 'task' => $climbId]))->assertOk();

    expect(taskPivotStatus($job, $climbId))->toBe(FieldJobTaskStatus::InProgress->value);
});

test('identical report pdf jobs are not queued twice', function () {
    config(['queue.default' => 'database']);
    [, $job, $climbId] = taskStatusJob();

    GenerateFieldJobTaskReport::dispatch($job, $climbId);
    GenerateFieldJobTaskReport::dispatch($job, $climbId);

    expect(DB::table('jobs')->count())->toBe(1);
});

test('completing a task stores that task report pdf', function () {
    [$user, $job, $climbId] = taskStatusJob();
    $this->actingAs($user);

    $this->post(route('job.complete', $job), ['task' => $climbId])
        ->assertRedirect(route('job.work', $job));

    $job->refresh()->load('taskTemplates');
    $climb = $job->taskTemplates->firstWhere('id', $climbId);
    $audit = $job->taskTemplates->firstWhere('name', 'Audit');

    expect($climb?->pivot?->report_media_id)->not->toBeNull()
        ->and($audit?->pivot?->report_media_id)->toBeNull();
});
