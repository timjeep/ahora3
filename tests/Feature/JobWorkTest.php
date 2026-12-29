<?php

use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Support\FormDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('an assigned crew member opens the job summary with directions and tasks', function () {
    [$manager, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do',
    ]);

    $form = $contractor->forms()->create([
        'name' => 'Work summary form',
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
        'identifier' => 'SITE-WORK',
        'name' => 'Work tower',
    ]);

    $crewRole = Role::query()->create([
        'name' => 'Contractor crew',
        'slug' => 'contractor-crew-work',
        'permissions' => ['contractor.job.do'],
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

    $job = $contractor->fieldJobs()->create([
        'name' => 'Work visit',
        'client_id' => $client->id,
        'site_id' => $site->id,
        'task_template_id' => $climb->id,
        'form_version_id' => $version->id,
        'assigned_on' => '2026-12-26',
        'po_number' => 'PO-22',
        'scope' => 'Inspect the tower',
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
    $job->assignees()->attach($crew->id);

    $this->actingAs($crew);
    $this->get(route('job.work', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Work')
            ->where('job.name', 'Work visit')
            ->where('job.po_number', 'PO-22')
            ->where('job.scope', 'Inspect the tower')
            ->where('site.identifier', 'SITE-WORK')
            ->where('client.name', $client->name)
            ->has('tasks', 2)
            ->where('tasks.0.name', 'Climb')
            ->where('tasks.0.status', 'not_started')
            ->where('tasks.1.name', 'Audit')
            ->where('tasks.1.status', 'not_started')
            ->where('directionsUrl', 'https://www.google.com/maps/dir/?api=1&destination=SITE-WORK%20Work%20tower'));

    $this->get(route('job.fill', ['job' => $job, 'task' => $audit->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Fill')
            ->where('activeTaskId', $audit->id)
            ->has('tasks', 2));

    $this->actingAs($manager);
    $this->get(route('job.work', $job))->assertOk();
});

test('a crew member cannot open another crew job summary', function () {
    [, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do',
    ]);

    $form = $contractor->forms()->create([
        'name' => 'Hidden work form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize(FormDefinition::blank()),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Hidden climb',
        'section_kinds' => ['site'],
    ]);
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'SITE-HIDE',
        'name' => 'Hidden tower',
    ]);
    $job = $contractor->fieldJobs()->create([
        'name' => 'Hidden visit',
        'client_id' => $client->id,
        'site_id' => $site->id,
        'task_template_id' => $task->id,
        'form_version_id' => $version->id,
        'status' => FieldJob::STATUS_CREATED,
    ]);

    $crewRole = Role::query()->create([
        'name' => 'Other crew',
        'slug' => 'contractor-crew-hidden',
        'permissions' => ['contractor.job.do'],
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

    $this->actingAs($crew);
    $this->get(route('job.work', $job))->assertUnauthorized();
});
