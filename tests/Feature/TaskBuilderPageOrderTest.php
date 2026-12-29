<?php

use App\Models\Role;
use App\Models\TaskTemplate;
use App\Support\FormDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('saving a task keeps the page order from the builder', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['form.view', 'form.edit']);
    $this->actingAs($user);

    $this->post(route('task.start'), [
        'name' => 'Page order',
        'task_type' => 'preventive',
    ])->assertRedirect();
    $task = TaskTemplate::query()->first();

    $firstId = (string) Str::uuid();
    $secondId = (string) Str::uuid();
    $firstField = (string) Str::uuid();
    $secondField = (string) Str::uuid();
    $definition = FormDefinition::blank();
    $definition['sections'][0]['pages'] = [
        [
            'id' => $secondId,
            'title' => 'Second page',
            'blocks' => [[
                'id' => $secondField,
                'type' => 'text',
                'label' => 'Second field',
                'config' => ['required' => false],
            ]],
        ],
        [
            'id' => $firstId,
            'title' => 'First page',
            'blocks' => [[
                'id' => $firstField,
                'type' => 'text',
                'label' => 'First field',
                'config' => ['required' => true],
            ]],
        ],
    ];

    $this->put(route('task.builder', $task), [
        'name' => 'Page order',
        'task_type' => 'preventive',
        'definition' => $definition,
    ])->assertRedirect();

    $pages = $task->fresh()->form->definition['sections'][0]['pages'];

    expect($pages)->toHaveCount(2)
        ->and($pages[0]['id'])->toBe($secondId)
        ->and($pages[0]['title'])->toBe('Second page')
        ->and($pages[0]['blocks'][0]['id'])->toBe($secondField)
        ->and($pages[1]['id'])->toBe($firstId)
        ->and($pages[1]['title'])->toBe('First page')
        ->and($pages[1]['blocks'][0]['id'])->toBe($firstField);
});
