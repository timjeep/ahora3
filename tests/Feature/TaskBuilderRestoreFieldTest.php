<?php

use App\Models\Role;
use App\Models\TaskTemplate;
use App\Support\FormDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('the task builder lists published versions so removed fields can be restored', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['form.view', 'form.edit']);
    $this->actingAs($user);

    $this->post(route('task.start'), [
        'name' => 'Restore climb',
        'task_type' => 'preventive',
    ])->assertRedirect();
    $task = TaskTemplate::query()->first();

    $keptId = (string) Str::uuid();
    $removedId = (string) Str::uuid();
    $definition = FormDefinition::blank();
    $definition['sections'][0]['pages'][0]['blocks'] = [
        [
            'id' => $keptId,
            'type' => 'text',
            'label' => 'Site name',
            'config' => ['required' => true],
        ],
        [
            'id' => $removedId,
            'type' => 'photos',
            'label' => 'Tower photos',
            'config' => ['min' => 1, 'max' => 2, 'frontPage' => true],
        ],
    ];

    $this->post(route('task.builder.publish', $task), [
        'name' => 'Restore climb',
        'task_type' => 'preventive',
        'definition' => $definition,
    ])->assertRedirect(route('task.edit', $task));

    $published = $task->fresh()->form->publishedVersion;
    expect($published)->not->toBeNull();

    $withoutRemoved = FormDefinition::blank();
    $withoutRemoved['sections'][0]['id'] = $task->form->definition['sections'][0]['id'];
    $withoutRemoved['sections'][0]['pages'][0]['id'] = $task->form->definition['sections'][0]['pages'][0]['id'];
    $withoutRemoved['sections'][0]['pages'][0]['blocks'] = [
        [
            'id' => $keptId,
            'type' => 'text',
            'label' => 'Site name',
            'config' => ['required' => true],
        ],
    ];

    $this->put(route('task.builder', $task), [
        'name' => 'Restore climb',
        'task_type' => 'preventive',
        'definition' => $withoutRemoved,
        'autosave' => true,
    ])->assertRedirect();

    $this->get(route('task.edit', $task))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('form/Edit')
            ->has('versions', 1)
            ->where('versions.0.id', $published->id)
            ->where('versions.0.definition.sections.0.pages.0.blocks.1.id', $removedId)
            ->where('versions.0.definition.sections.0.pages.0.blocks.1.label', 'Tower photos')
            ->where('form.definition.sections.0.pages.0.blocks', fn ($blocks) => collect($blocks)->pluck('id')->all() === [$keptId]));

    $restored = $withoutRemoved;
    $restored['sections'][0]['pages'][0]['blocks'][] = [
        'id' => $removedId,
        'type' => 'photos',
        'label' => 'Tower photos',
        'config' => ['min' => 1, 'max' => 2, 'frontPage' => true],
    ];

    $this->put(route('task.builder', $task), [
        'name' => 'Restore climb',
        'task_type' => 'preventive',
        'definition' => $restored,
        'autosave' => true,
    ])->assertRedirect();

    $blocks = collect($task->fresh()->form->definition['sections'][0]['pages'][0]['blocks'])->keyBy('id');

    expect($blocks)->toHaveCount(2)
        ->and($blocks[$removedId]['label'])->toBe('Tower photos')
        ->and($blocks[$removedId]['config']['frontPage'])->toBeTrue();
});
