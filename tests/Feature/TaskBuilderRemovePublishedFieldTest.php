<?php

use App\Models\Answer;
use App\Models\FieldJob;
use App\Models\Role;
use App\Models\Site;
use App\Models\TaskTemplate;
use App\Support\FormDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('the task builder reports published fields and saved answers for removal warnings', function () {
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do',
    ]);
    $this->actingAs($user);

    $this->post(route('task.start'), [
        'name' => 'Published climb',
        'task_type' => 'preventive',
    ])->assertRedirect();
    $task = TaskTemplate::query()->first();

    $publishedId = (string) Str::uuid();
    $definition = FormDefinition::blank();
    $definition['sections'][0]['pages'][0]['blocks'] = [
        [
            'id' => $publishedId,
            'type' => 'text',
            'label' => 'Site name',
            'config' => ['required' => true],
        ],
    ];

    $this->get(route('task.edit', $task))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('form/Edit')
            ->where('publishedBlockIds', [])
            ->where('answeredBlockIds', []));

    $this->post(route('task.builder.publish', $task), [
        'name' => 'Published climb',
        'task_type' => 'preventive',
        'definition' => $definition,
    ])->assertRedirect(route('task.edit', $task));

    $this->get(route('task.edit', $task))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('form/Edit')
            ->where('publishedBlockIds', [$publishedId])
            ->where('answeredBlockIds', []));

    $version = $task->fresh()->form->publishedVersion;
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'EL303',
        'name' => 'Hatchet Bay',
    ]);
    $job = $contractor->fieldJobs()->create([
        'name' => 'Fault Recovery',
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
    $job->assignees()->attach($user->id);

    $this->putJson(route('job.answer', $job), [
        'block_id' => $publishedId,
        'section_kind' => 'site',
        'value' => ['text' => 'Hatchet Bay'],
    ])->assertOk();

    expect(Answer::query()->where('block_id', $publishedId)->exists())->toBeTrue();

    $this->get(route('task.edit', $task))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('form/Edit')
            ->where('publishedBlockIds', [$publishedId])
            ->where('answeredBlockIds', [$publishedId]));

    $draftId = (string) Str::uuid();
    $withDraft = $task->fresh()->form->definition;
    $withDraft['sections'][0]['pages'][0]['blocks'][] = [
        'id' => $draftId,
        'type' => 'text',
        'label' => 'Notes',
        'config' => ['required' => false],
    ];

    $this->put(route('task.builder', $task), [
        'name' => 'Published climb',
        'task_type' => 'preventive',
        'definition' => $withDraft,
        'autosave' => true,
    ])->assertRedirect();

    $this->get(route('task.edit', $task))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('publishedBlockIds', [$publishedId])
            ->where('answeredBlockIds', [$publishedId])
            ->where('form.definition.sections.0.pages.0.blocks.1.id', $draftId));
});

test('the form builder removes fields with a trash icon', function () {
    $editor = file_get_contents(resource_path('js/components/FormPagesEditor.vue'));

    expect($editor)
        ->toContain('aria-label="Remove field"')
        ->toContain('title="Remove field"')
        ->toContain('<Trash2 class="h-4 w-4" />')
        ->not->toContain('>Remove</Button>');
});
