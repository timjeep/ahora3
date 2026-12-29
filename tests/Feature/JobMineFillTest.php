<?php

use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Support\FormDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function mineFillFormDefinition(): array
{
    $definition = FormDefinition::blank();
    $definition['sections'][0]['pages'][0]['blocks'][] = [
        'id' => (string) Str::uuid(),
        'type' => 'text',
        'label' => 'Site name',
        'config' => [],
        'reportStyle' => ['textSize' => 'base', 'width' => 'full', 'tone' => 'default'],
    ];
    $definition['sections'][0]['pages'][] = [
        'id' => (string) Str::uuid(),
        'title' => 'Photos',
        'blocks' => [],
    ];

    return FormDefinition::normalize($definition);
}

test('an assigned crew member opens my jobs and fills the job form', function () {
    [$manager, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do',
    ]);

    $form = $contractor->forms()->create([
        'name' => 'Tower inspection',
        'status' => Form::STATUS_DRAFT,
        'definition' => mineFillFormDefinition(),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Climb',
        'section_kinds' => ['site'],
    ]);
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'SITE-MINE',
        'name' => 'North tower',
    ]);

    $crewRole = Role::query()->create([
        'name' => 'Contractor crew',
        'slug' => 'contractor-crew',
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
        'name' => 'Crew visit',
        'client_id' => $client->id,
        'site_id' => $site->id,
        'task_template_id' => $task->id,
        'form_version_id' => $version->id,
        'status' => FieldJob::STATUS_CREATED,
    ]);
    $job->taskTemplates()->attach($task->id, [
        'form_version_id' => $version->id,
        'task_order' => 0,
    ]);
    $job->assignees()->attach($crew->id);

    $this->actingAs($crew);
    $this->get(route('job.mine'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('job/List')->where('mine', true));
    $this->getJson(route('job.data', ['mine' => 1]))
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Crew visit');
    $this->get(route('job.edit', $job))->assertUnauthorized();
    $this->get(route('job.work', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Work')
            ->where('job.name', 'Crew visit')
            ->has('tasks', 1)
            ->where('tasks.0.name', 'Climb'));
    $this->get(route('job.fill', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Fill')
            ->where('job.name', 'Crew visit')
            ->has('sections', 1)
            ->has('sections.0.pages', 2)
            ->where('sections.0.pages.1.title', 'Photos'));

    $this->actingAs($manager);
    $this->get(route('job.list'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('job/List')->where('mine', false));
});
