<?php

use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Role;
use App\Models\Site;
use App\Models\TaskTemplate;
use App\Support\FormDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('task builder saves photo orientation and required flags for every field', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['form.view', 'form.edit']);
    $this->actingAs($user);

    $this->post(route('task.start'), [
        'name' => 'Photo climb',
        'task_type' => 'preventive',
    ])->assertRedirect();
    $task = TaskTemplate::query()->first();

    $textId = (string) Str::uuid();
    $optionalId = (string) Str::uuid();
    $photoId = (string) Str::uuid();
    $staticId = (string) Str::uuid();
    $definition = FormDefinition::blank();
    $definition['sections'][0]['pages'][0]['blocks'] = [
        [
            'id' => $textId,
            'type' => 'text',
            'label' => 'Site name',
            'config' => ['required' => true],
        ],
        [
            'id' => $optionalId,
            'type' => 'longtext',
            'label' => 'Notes',
            'config' => ['required' => false],
        ],
        [
            'id' => $photoId,
            'type' => 'photos',
            'label' => 'Tower photos',
            'config' => ['required' => false, 'min' => 0, 'max' => 2, 'orientation' => 'portrait'],
        ],
        [
            'id' => $staticId,
            'type' => 'static',
            'label' => 'Stand clear',
            'config' => ['required' => true],
        ],
    ];

    $this->put(route('task.builder', $task), [
        'name' => 'Photo climb',
        'task_type' => 'preventive',
        'definition' => $definition,
    ])->assertRedirect();

    $blocks = collect($task->fresh()->form->definition['sections'][0]['pages'][0]['blocks'])->keyBy('id');

    expect($blocks[$textId]['config']['required'])->toBeTrue()
        ->and($blocks[$optionalId]['config']['required'])->toBeFalse()
        ->and($blocks[$photoId]['config']['orientation'])->toBe('portrait')
        ->and($blocks[$photoId]['config']['required'])->toBeFalse()
        ->and($blocks[$photoId]['config']['min'])->toBe(0)
        ->and($blocks[$staticId]['config']['required'])->toBeFalse()
        ->and(FormDefinition::normalizePhotoConfig(['required' => true, 'orientation' => 'portrait']))->toMatchArray([
            'required' => true,
            'min' => 1,
            'orientation' => 'portrait',
        ]);
});

test('doing a task includes required flags and photo orientation', function () {
    [$manager, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do',
    ]);

    $requiredId = (string) Str::uuid();
    $optionalId = (string) Str::uuid();
    $photoId = (string) Str::uuid();
    $definition = FormDefinition::blank();
    $definition['sections'][0]['pages'][0]['blocks'] = [
        [
            'id' => $requiredId,
            'type' => 'text',
            'label' => 'Site name',
            'config' => ['required' => true],
        ],
        [
            'id' => $optionalId,
            'type' => 'boolean',
            'label' => 'Gate locked',
            'config' => ['required' => false],
        ],
        [
            'id' => $photoId,
            'type' => 'photos',
            'label' => 'Tower photos',
            'config' => ['min' => 1, 'max' => 1, 'orientation' => 'portrait'],
        ],
    ];

    $form = $contractor->forms()->create([
        'name' => 'Required fill form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize($definition),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Required climb',
        'section_kinds' => ['site'],
    ]);
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'SITE-OPT',
        'name' => 'Option tower',
    ]);
    $job = $contractor->fieldJobs()->create([
        'name' => 'Option visit',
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
    $job->assignees()->attach($manager->id);

    $this->actingAs($manager);
    $this->get(route('job.fill', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Fill')
            ->where('sections.0.pages.0.blocks.0.config.required', true)
            ->where('sections.0.pages.0.blocks.1.config.required', false)
            ->where('sections.0.pages.0.blocks.2.config.required', true)
            ->where('sections.0.pages.0.blocks.2.config.orientation', 'portrait'));
});
