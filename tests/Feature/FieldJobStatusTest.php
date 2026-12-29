<?php

use App\Models\Client;
use App\Models\Contractor;
use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Role;
use App\Models\Site;
use App\Models\TaskTemplate;
use App\Models\User;
use App\Support\FormDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * @return array{0: User, 1: Contractor, 2: Client, 3: FieldJob, 4: string, 5: TaskTemplate, 6: Site}
 */
function fieldJobStatusFixture(): array
{
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do',
    ]);

    $textId = (string) Str::uuid();
    $definition = FormDefinition::blank();
    $definition['sections'][0]['pages'][0]['blocks'][] = [
        'id' => $textId,
        'type' => 'text',
        'label' => 'Site name',
        'config' => [],
    ];

    $form = $contractor->forms()->create([
        'name' => 'Status form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize($definition),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Status climb',
        'section_kinds' => ['site'],
    ]);
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'SITE-JOB-STATUS',
        'name' => 'Status tower',
    ]);
    $job = $contractor->fieldJobs()->create([
        'name' => 'Status visit',
        'client_id' => $client->id,
        'site_id' => $site->id,
        'task_template_id' => $task->id,
        'form_version_id' => $version->id,
        'status' => FieldJob::STATUS_CREATED,
        'assigned_on' => '2026-12-27',
    ]);
    $job->taskTemplates()->attach($task->id, [
        'form_version_id' => $version->id,
        'task_order' => 0,
    ]);
    $job->assignees()->attach($user->id);

    return [$user, $contractor, $client, $job, $textId, $task, $site];
}

test('field jobs use created, in progress, completed, and cancelled', function () {
    expect(FieldJob::STATUSES)->toBe([
        'created',
        'in_progress',
        'completed',
        'cancelled',
    ])->and(FieldJob::OPEN_STATUSES)->toBe([
        'created',
        'in_progress',
    ]);

    [$user, , , $job] = fieldJobStatusFixture();
    $this->actingAs($user);

    $this->get(route('job.edit', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Edit')
            ->where('statuses', FieldJob::STATUSES)
            ->where('job.status', FieldJob::STATUS_CREATED));
});

test('creating a job with crew leaves it created until work starts', function () {
    [$user, $contractor, $client, , , $task, $site] = fieldJobStatusFixture();
    $this->actingAs($user);

    $this->post(route('job.create'), [
        'name' => 'Created visit',
        'task_template_ids' => [$task->id],
        'assigned_on' => '2026-12-27',
        'site_id' => $site->id,
        'client_id' => $client->id,
        'assignee_ids' => [$user->id],
    ])->assertRedirect();

    expect(FieldJob::query()->where('name', 'Created visit')->value('status'))
        ->toBe(FieldJob::STATUS_CREATED);
});

test('saving an answer moves a created job to in progress', function () {
    [$user, , , $job, $textId] = fieldJobStatusFixture();
    $this->actingAs($user);

    $this->putJson(route('job.answer', $job), [
        'block_id' => $textId,
        'section_kind' => 'site',
        'value' => ['text' => 'North tower'],
    ])->assertOk();

    expect($job->fresh()->status)->toBe(FieldJob::STATUS_IN_PROGRESS);
});

test('an editor can cancel a job and old statuses are rejected', function () {
    [$user, , , $job] = fieldJobStatusFixture();
    $this->actingAs($user);

    $this->post(route('job.status', $job), [
        'status' => FieldJob::STATUS_CANCELLED,
    ])->assertRedirect();

    expect($job->fresh()->status)->toBe(FieldJob::STATUS_CANCELLED);

    $this->post(route('job.status', $job), [
        'status' => 'assigned',
    ])->assertSessionHasErrors('status');
});

test('assigned crew can start a created job', function () {
    [, $contractor, , $job] = fieldJobStatusFixture();

    $crewRole = Role::query()->create([
        'name' => 'Status crew',
        'slug' => 'contractor-crew-status',
        'permissions' => ['contractor.job.do', 'contractor.job.view'],
    ]);
    $crew = User::factory()->create([
        'current_roleable_type' => $contractor::class,
        'current_roleable_id' => $contractor->id,
    ]);
    $crew->roleAssignments()->create([
        'role_id' => $crewRole->id,
        'roleable_type' => $contractor::class,
        'roleable_id' => $contractor->id,
    ]);
    $job->assignees()->sync([$crew->id]);

    $this->actingAs($crew);
    $this->post(route('job.status', $job), [
        'status' => FieldJob::STATUS_IN_PROGRESS,
    ])->assertRedirect();

    expect($job->fresh()->status)->toBe(FieldJob::STATUS_IN_PROGRESS);
});

test('legacy field job statuses are remapped', function () {
    [, , , $job] = fieldJobStatusFixture();

    DB::table('field_jobs')->where('id', $job->id)->update(['status' => 'assigned']);
    $started = FieldJob::query()->create([
        'contractor_id' => $job->contractor_id,
        'name' => 'Started visit',
        'client_id' => $job->client_id,
        'site_id' => $job->site_id,
        'task_template_id' => $job->task_template_id,
        'form_version_id' => $job->form_version_id,
        'status' => 'started',
    ]);
    $closed = FieldJob::query()->create([
        'contractor_id' => $job->contractor_id,
        'name' => 'Closed visit',
        'client_id' => $job->client_id,
        'site_id' => $job->site_id,
        'task_template_id' => $job->task_template_id,
        'form_version_id' => $job->form_version_id,
        'status' => 'closed',
    ]);

    $migration = require database_path('migrations/2026_12_27_111328_remap_field_job_statuses.php');
    $migration->up();

    expect($job->fresh()->status)->toBe(FieldJob::STATUS_IN_PROGRESS)
        ->and($started->fresh()->status)->toBe(FieldJob::STATUS_IN_PROGRESS)
        ->and($closed->fresh()->status)->toBe(FieldJob::STATUS_CANCELLED);
});
