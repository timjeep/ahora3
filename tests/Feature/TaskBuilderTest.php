<?php

use App\Models\Answer;
use App\Models\FieldJob;
use App\Models\Form;
use App\Models\ReportFormat;
use App\Models\Role;
use App\Models\Site;
use App\Models\TaskTemplate;
use App\Support\FieldValue;
use App\Support\FormDefinition;
use App\Support\ReportFormatDefinition;
use App\Support\Units;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('measured values stay in small metric units and convert at the edges', function () {
    expect(Units::lengthToMillimetres(1, 'short', 'sae'))->toBe(25.4)
        ->and(Units::lengthToMillimetres(2, 'long', 'metric'))->toBe(2000.0)
        ->and(Units::lengthToMillimetres(1, 'long', 'sae'))->toBe(304.8)
        ->and(Units::lengthFromMillimetres(25.4, 'short', 'sae'))->toBe(1.0)
        ->and(Units::areaToSquareMillimetres(1, 'sae'))->toBe(645.2)
        ->and(FieldValue::display('distance', ['mm' => 25.4], ['scale' => 'short'], 'sae'))->toBe('1 in')
        ->and(FieldValue::display('distance', ['mm' => 25.4], ['scale' => 'short'], 'metric'))->toBe('25.4 mm')
        ->and(FieldValue::display('ohms', ['milliohms' => 1500], [], 'metric'))->toBe('1.5 Ω')
        ->and(FieldValue::display('phone', ['text' => '555-0100'], [], 'metric'))->toBe('555-0100')
        ->and(FieldValue::display('select', ['option' => 'Yes', 'other' => 'Custom'], [], 'metric'))->toBe('Yes, Custom')
        ->and(FieldValue::display('issues', ['items' => [['severity' => 'H', 'description' => 'Loose bolt']]], [], 'metric'))->toBe('H Loose bolt')
        ->and(FieldValue::display('decision', ['option' => 'yes'], ['options' => [['value' => 'yes', 'label' => 'Yes', 'pages' => []]]], 'metric'))->toBe('Yes');
});

test('a task keeps its form separate from report placement and pins the chosen format', function () {
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view', 'client.view', 'client.edit',
    ]);
    $this->actingAs($user);

    $this->post(route('report-format.create'))->assertRedirect();
    $required = ReportFormat::query()->first();
    $this->put(route('report-format.update', $required), [
        'name' => 'Required format',
        'definition' => array_replace_recursive(ReportFormatDefinition::blank(), [
            'header' => 'Required header',
            'footer' => 'Required footer',
        ]),
    ])->assertRedirect(route('report-format.edit', $required));

    $this->get(route('report-format.list'))->assertOk()->assertInertia(fn ($page) => $page->component('report-format/List'));
    $this->getJson(route('report-format.data', ['name' => 'Required']))
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Required format')
        ->assertJsonCount(1, 'data');

    $clientFormat = $contractor->reportFormats()->create([
        'name' => 'Client format',
        'definition' => array_replace_recursive(ReportFormatDefinition::blank(), [
            'header' => 'Client header',
        ]),
    ]);

    $this->put(route('contractor.client.update', $client), [
        'name' => $client->name,
        'units' => 'sae',
        'report_format_id' => $clientFormat->id,
    ])->assertRedirect(route('contractor.client.edit', $client));
    expect($client->fresh()->units)->toBe('sae')
        ->and($client->fresh()->report_format_id)->toBe($clientFormat->id);

    $this->post(route('task.start'), [
        'name' => 'Climb',
        'task_type' => 'preventive',
    ])->assertRedirect();
    $requiredTask = TaskTemplate::query()->first();
    $built = taskBuilderDocument([
        ['type' => 'phone', 'label' => 'Telephone', 'config' => ['required' => true, 'comment' => true]],
        ['type' => 'distance', 'label' => 'Gap', 'config' => ['scale' => 'short']],
        ['type' => 'issues', 'label' => 'Issues', 'config' => []],
    ]);
    $this->post(route('task.builder.publish', $requiredTask), [
        'name' => 'Climb',
        'task_type' => 'preventive',
        'report_format_id' => $required->id,
        'definition' => $built['definition'],
        'placement' => $built['placement'],
    ])->assertRedirect(route('task.edit', $requiredTask));

    $requiredTask->refresh();
    expect($requiredTask->task_type)->toBe('preventive')
        ->and($requiredTask->report_format_id)->toBe($required->id)
        ->and($requiredTask->form->status)->toBe(Form::STATUS_PUBLISHED)
        ->and($requiredTask->placement['sections'][0]['order'][0])->toBe($built['distanceId']);

    $this->get(route('task.edit', $requiredTask))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('form/Edit')->where('task.id', $requiredTask->id));

    $this->post(route('task.start'), [
        'name' => 'Climb',
        'task_type' => 'preventive',
    ])->assertRedirect();
    $openTask = TaskTemplate::query()->whereKeyNot($requiredTask->id)->first();
    $open = taskBuilderDocument([
        ['type' => 'text', 'label' => 'Note', 'config' => []],
    ]);
    $this->post(route('task.builder.publish', $openTask), [
        'name' => 'Notes',
        'task_type' => 'preventive',
        'definition' => $open['definition'],
        'placement' => $open['placement'],
    ])->assertRedirect(route('task.edit', $openTask));

    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'SITE-9',
        'name' => 'East tower',
    ]);

    $this->post(route('job.create'), [
        'name' => 'Format visit',
        'task_template_ids' => [$requiredTask->id, $openTask->id],
        'assigned_on' => '2026-11-12',
        'site_id' => $site->id,
        'client_id' => $client->id,
        'assignee_ids' => [$user->id],
    ])->assertRedirect();

    $job = FieldJob::query()->first();
    $pinnedPlacement = $job->taskTemplates()->first()->pivot->placement;
    expect($pinnedPlacement['sections'][0]['order'][0])->toBe($built['distanceId'])
        ->and($pinnedPlacement['sections'][0]['styles'][$built['distanceId']]['width'])->toBe('half');

    $requiredTask->placement = ['sections' => []];
    $requiredTask->save();
    $this->put(route('job.update', $job), [
        'name' => 'Format visit',
        'task_template_ids' => [$requiredTask->id, $openTask->id],
        'assigned_on' => '2026-11-12',
        'site_id' => $site->id,
        'client_id' => $client->id,
        'assignee_ids' => [$user->id],
    ])->assertRedirect();
    expect($job->fresh()->taskTemplates()->first()->pivot->placement['sections'][0]['order'][0])->toBe($built['distanceId']);

    $this->put(route('job.answers', $job), [
        'task' => $requiredTask->id,
        'answers' => [
            [
                'block_id' => $built['phoneId'],
                'section_kind' => 'site',
                'value' => ['text' => '555-0100', 'comment' => 'After hours'],
            ],
            [
                'block_id' => $built['distanceId'],
                'section_kind' => 'site',
                'value' => ['mm' => 25.4],
            ],
            [
                'block_id' => $built['issuesId'],
                'section_kind' => 'site',
                'value' => ['items' => [['severity' => 'H', 'description' => 'Loose bolt']]],
            ],
        ],
    ])->assertRedirect(route('job.fill', ['job' => $job, 'task' => $requiredTask->id]));

    expect(Answer::query()->where('block_id', $built['distanceId'])->first()->value['mm'])->toBe(25.4);

    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('reports', 2)
            ->where('reports.0.format.header', 'Required header')
            ->where('reports.1.format.header', 'Client header')
            ->where('reports.0.sections.0.instances.0.blocks.0.display', '1 in')
            ->where('reports.0.sections.0.instances.0.blocks.0.reportStyle.width', 50)
            ->where('reports.0.sections.0.outline.0.title', 'Site')
            ->where('reports.0.sections.0.outline.0.toc', true)
            ->where('reports.0.sections.0.instances.0.outline.0.rows.0.blocks.0.display', '1 in'));

    $required->update([
        'definition' => array_replace_recursive($required->definition, ['header' => 'Changed live']),
    ]);

    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('reports.0.format.header', 'Changed live'));

    $this->post(route('job.generate', $job))->assertRedirect(route('job.report', $job));

    $required->update([
        'definition' => array_replace_recursive($required->fresh()->definition, ['header' => 'Changed after pin']),
    ]);
    $clientFormat->update([
        'definition' => array_replace_recursive($clientFormat->fresh()->definition, ['header' => 'Client changed']),
    ]);

    $pivots = $job->fresh()->taskTemplates()->get()->keyBy('id');
    expect($pivots[$requiredTask->id]->pivot->report_format_definition['header'])->toBe('Changed live')
        ->and($pivots[$openTask->id]->pivot->report_format_definition['header'])->toBe('Client header');

    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('reports.0.format.header', 'Changed live')
            ->where('reports.1.format.header', 'Client header')
            ->where('reports.0.sections.0.instances.0.blocks.2.display', 'H Loose bolt'));
});

test('unpublishing a task hides it from new jobs and leaves jobs that already use it', function () {
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit',
    ]);
    $this->actingAs($user);

    $this->post(route('task.start'), [
        'name' => 'Climb',
        'task_type' => 'preventive',
    ])->assertRedirect();
    $task = TaskTemplate::query()->first();
    $built = taskBuilderDocument([
        ['type' => 'text', 'label' => 'Note', 'config' => []],
    ]);
    $this->post(route('task.builder.publish', $task), [
        'name' => 'Climb',
        'task_type' => 'preventive',
        'definition' => $built['definition'],
        'placement' => $built['placement'],
    ])->assertRedirect();

    $this->get(route('job.new'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('tasks', function ($tasks) use ($task): bool {
            return collect($tasks)->contains('id', $task->id);
        }));

    $built['definition']['sections'][0]['pages'][0]['blocks'][0]['label'] = 'Updated note';
    $this->put(route('task.builder', $task), [
        'name' => 'Climb',
        'task_type' => 'preventive',
        'definition' => $built['definition'],
        'placement' => $built['placement'],
        'apply_to' => 'new',
    ])->assertRedirect();
    expect($task->fresh()->form->status)->toBe(Form::STATUS_PUBLISHED)
        ->and($task->form->publishedVersion->definition['sections'][0]['pages'][0]['blocks'][0]['label'])->toBe('Updated note');

    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'SITE-3',
        'name' => 'West tower',
    ]);
    $this->post(route('job.create'), [
        'name' => 'Published visit',
        'task_template_ids' => [$task->id],
        'assigned_on' => '2026-11-12',
        'site_id' => $site->id,
        'client_id' => $client->id,
        'assignee_ids' => [$user->id],
    ])->assertRedirect();

    $this->post(route('task.builder.unpublish', $task), [
        'name' => 'Climb',
        'task_type' => 'preventive',
        'definition' => $built['definition'],
        'placement' => $built['placement'],
    ])->assertRedirect();
    expect($task->fresh()->form->status)->toBe(Form::STATUS_DRAFT)
        ->and($task->form->published_version_id)->not->toBeNull();

    $this->get(route('job.new'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('tasks', function ($tasks) use ($task): bool {
            return collect($tasks)->doesntContain('id', $task->id);
        }));

    $this->post(route('job.create'), [
        'name' => 'Should fail',
        'task_template_ids' => [$task->id],
        'assigned_on' => '2026-11-12',
        'site_id' => $site->id,
        'client_id' => $client->id,
        'assignee_ids' => [$user->id],
    ])->assertSessionHasErrors('task_template_ids');

    $job = FieldJob::query()->first();
    $this->put(route('job.update', $job), [
        'name' => 'Published visit',
        'task_template_ids' => [$task->id],
        'assigned_on' => '2026-11-12',
        'site_id' => $site->id,
        'client_id' => $client->id,
        'assignee_ids' => [$user->id],
    ])->assertRedirect();
});

test('saving a published task can update in-progress jobs or every job', function () {
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit',
    ]);
    $this->actingAs($user);

    $this->post(route('task.start'), [
        'name' => 'Climb',
        'task_type' => 'preventive',
    ])->assertRedirect();
    $task = TaskTemplate::query()->first();
    $built = taskBuilderDocument([
        ['type' => 'text', 'label' => 'Note', 'config' => []],
    ]);
    $this->post(route('task.builder.publish', $task), [
        'name' => 'Climb',
        'task_type' => 'preventive',
        'definition' => $built['definition'],
        'placement' => $built['placement'],
    ])->assertRedirect();

    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'SITE-4',
        'name' => 'West tower',
    ]);
    $jobPayload = [
        'task_template_ids' => [$task->id],
        'assigned_on' => '2026-11-12',
        'site_id' => $site->id,
        'client_id' => $client->id,
        'assignee_ids' => [$user->id],
    ];
    $this->post(route('job.create'), ['name' => 'Open visit', ...$jobPayload])->assertRedirect();
    $this->post(route('job.create'), ['name' => 'Finished visit', ...$jobPayload])->assertRedirect();

    $open = FieldJob::query()->where('name', 'Open visit')->first();
    $finished = FieldJob::query()->where('name', 'Finished visit')->first();
    $open->status = FieldJob::STATUS_IN_PROGRESS;
    $open->save();
    $finished->status = FieldJob::STATUS_CANCELLED;
    $finished->save();
    $originalVersion = $open->form_version_id;

    $built['placement']['sections'][0]['styles'] = ['width' => 'half'];
    $this->put(route('task.builder', $task), [
        'name' => 'Climb',
        'task_type' => 'preventive',
        'definition' => $built['definition'],
        'placement' => $built['placement'],
        'apply_to' => 'open',
    ])->assertRedirect();

    $openPivot = $open->fresh()->taskTemplates()->first()->pivot;
    $finishedPivot = $finished->fresh()->taskTemplates()->first()->pivot;
    expect($openPivot->form_version_id)->not->toBe($originalVersion)
        ->and($open->fresh()->form_version_id)->toBe($openPivot->form_version_id)
        ->and($openPivot->placement['sections'][0]['styles'])->toBe(['width' => 'half'])
        ->and($finishedPivot->form_version_id)->toBe($originalVersion);

    $this->put(route('task.builder', $task), [
        'name' => 'Climb',
        'task_type' => 'preventive',
        'definition' => $built['definition'],
        'placement' => $built['placement'],
        'apply_to' => 'all',
    ])->assertRedirect();

    expect($finished->fresh()->taskTemplates()->first()->pivot->form_version_id)
        ->toBe($open->fresh()->taskTemplates()->first()->pivot->form_version_id);
});

test('a decision shows only the page for the chosen answer', function () {
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view',
    ]);
    $this->actingAs($user);

    $yes = (string) Str::uuid();
    $no = (string) Str::uuid();
    $decisionId = (string) Str::uuid();
    $fuelId = (string) Str::uuid();
    $reasonId = (string) Str::uuid();
    $definition = FormDefinition::blank();
    $definition['sections'][0]['pages'][0]['blocks'][] = [
        'id' => $decisionId,
        'type' => 'decision',
        'label' => 'Generator?',
        'config' => [
            'options' => [
                [
                    'value' => $yes,
                    'label' => 'Yes',
                    'pages' => [[
                        'id' => (string) Str::uuid(),
                        'title' => 'Generator',
                        'blocks' => [[
                            'id' => $fuelId,
                            'type' => 'text',
                            'label' => 'Fuel',
                            'config' => [],
                        ]],
                    ]],
                ],
                [
                    'value' => $no,
                    'label' => 'No',
                    'pages' => [[
                        'id' => (string) Str::uuid(),
                        'title' => 'No generator',
                        'blocks' => [[
                            'id' => $reasonId,
                            'type' => 'text',
                            'label' => 'Reason',
                            'config' => [],
                        ]],
                    ]],
                ],
            ],
        ],
    ];
    $definition = FormDefinition::normalize($definition);
    $duplicate = FormDefinition::duplicate($definition);
    expect($definition['sections'][0]['reportOrder'])->toBe([$decisionId, $fuelId, $reasonId])
        ->and(FormDefinition::blocksById($definition))->toHaveKeys([$decisionId, $fuelId, $reasonId])
        ->and($duplicate['sections'][0]['pages'][0]['blocks'][0]['id'])->not->toBe($decisionId)
        ->and($duplicate['sections'][0]['pages'][0]['blocks'][0]['config']['options'][0]['pages'][0]['blocks'][0]['id'])->not->toBe($fuelId);

    $this->post(route('task.start'), [
        'name' => 'Climb',
        'task_type' => 'preventive',
    ])->assertRedirect();
    $task = TaskTemplate::query()->first();
    $this->post(route('task.builder.publish', $task), [
        'name' => 'Power',
        'task_type' => 'preventive',
        'definition' => $definition,
        'placement' => [
            'sections' => [[
                'id' => $definition['sections'][0]['id'],
                'order' => $definition['sections'][0]['reportOrder'],
                'styles' => [],
            ]],
        ],
    ])->assertRedirect();

    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'SITE-POWER',
        'name' => 'Power tower',
    ]);
    $this->post(route('job.create'), [
        'name' => 'Power visit',
        'task_template_ids' => [$task->id],
        'assigned_on' => '2026-11-12',
        'site_id' => $site->id,
        'client_id' => $client->id,
        'assignee_ids' => [$user->id],
    ])->assertRedirect();
    $job = FieldJob::query()->where('name', 'Power visit')->first();

    $this->put(route('job.answers', $job), [
        'answers' => [
            ['block_id' => $decisionId, 'section_kind' => 'site', 'value' => ['option' => $yes]],
            ['block_id' => $fuelId, 'section_kind' => 'site', 'value' => ['text' => 'Diesel']],
            ['block_id' => $reasonId, 'section_kind' => 'site', 'value' => ['text' => 'City power']],
        ],
    ])->assertRedirect();

    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('reports.0.sections.0.instances.0.blocks', function ($blocks): bool {
            $labels = collect($blocks)->pluck('label')->all();
            $displays = collect($blocks)->pluck('display')->all();

            return $labels === ['Generator?', 'Fuel'] && $displays === ['Yes', 'Diesel'];
        }));

    $this->put(route('job.answers', $job), [
        'answers' => [
            ['block_id' => $decisionId, 'section_kind' => 'site', 'value' => ['option' => $no]],
        ],
    ])->assertRedirect();

    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('reports.0.sections.0.instances.0.blocks', function ($blocks): bool {
            return collect($blocks)->pluck('label')->all() === ['Generator?', 'Reason']
                && collect($blocks)->pluck('display')->all() === ['No', 'City power'];
        }));
});

test('autosave keeps a published task on its current version', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['form.view', 'form.edit']);
    $this->actingAs($user);

    $this->post(route('task.start'), [
        'name' => 'Climb',
        'task_type' => 'preventive',
    ])->assertRedirect();
    $task = TaskTemplate::query()->first();
    $built = taskBuilderDocument([
        ['type' => 'text', 'label' => 'Note', 'config' => ['required' => true]],
    ]);
    $this->post(route('task.builder.publish', $task), [
        'name' => 'Climb',
        'task_type' => 'preventive',
        'definition' => $built['definition'],
        'placement' => $built['placement'],
    ])->assertRedirect();

    $task->refresh();
    $versionId = $task->form->published_version_id;
    $built['definition']['sections'][0]['pages'][0]['blocks'][0]['label'] = 'Updated note';

    $this->put(route('task.builder', $task), [
        'name' => 'Climb',
        'task_type' => 'preventive',
        'definition' => $built['definition'],
        'placement' => $built['placement'],
        'autosave' => true,
    ])->assertRedirect(route('task.edit', $task))
        ->assertSessionMissing('success');

    $form = $task->form()->first();
    expect($form->status)->toBe(Form::STATUS_PUBLISHED)
        ->and($form->published_version_id)->toBe($versionId)
        ->and($form->versions)->toHaveCount(1)
        ->and($form->definition['sections'][0]['pages'][0]['blocks'][0]['label'])->toBe('Updated note')
        ->and($form->publishedVersion->definition['sections'][0]['pages'][0]['blocks'][0]['label'])->toBe('Note');

    $this->from(route('task.edit', $task))
        ->put(route('task.builder', $task), [
            'name' => 'Climb',
            'task_type' => 'preventive',
            'definition' => $built['definition'],
            'placement' => $built['placement'],
        ])->assertRedirect(route('task.edit', $task))
        ->assertSessionHasErrors('apply_to');
});

test('a task is created only after a name and type are given', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['form.view', 'form.edit']);
    $this->actingAs($user);

    $this->get(route('task.new'))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('form/Edit')
            ->where('task.id', null)
            ->where('task.name', '')
            ->where('task.task_type', null));

    $this->post(route('task.start'), [])
        ->assertSessionHasErrors(['name', 'task_type']);
    expect(TaskTemplate::query()->count())->toBe(0);

    $this->post(route('task.start'), [
        'name' => '  Climb  ',
        'task_type' => 'preventive',
    ])->assertRedirect();

    $task = TaskTemplate::query()->first();
    expect($task->name)->toBe('Climb')
        ->and($task->task_type)->toBe('preventive')
        ->and($task->form->name)->toBe('Climb');

    $this->from(route('task.edit', $task))
        ->put(route('task.builder', $task), [
            'name' => '   ',
            'task_type' => '',
            'definition' => FormDefinition::blank(),
            'placement' => ['sections' => []],
        ])->assertRedirect(route('task.edit', $task))
        ->assertSessionHasErrors(['name', 'task_type']);
});

test('the task list shows status and filters by status and task type', function () {
    [$user, $contractor] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['form.view']);
    $this->actingAs($user);

    $published = $contractor->forms()->create([
        'name' => 'Published form',
        'status' => Form::STATUS_PUBLISHED,
        'definition' => FormDefinition::blank(),
    ]);
    $draft = $contractor->forms()->create([
        'name' => 'Draft form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::blank(),
    ]);
    $contractor->taskTemplates()->create([
        'name' => 'Climb',
        'form_id' => $published->id,
        'task_type' => 'preventive',
        'section_kinds' => ['site'],
    ]);
    $contractor->taskTemplates()->create([
        'name' => 'Repair',
        'form_id' => $draft->id,
        'task_type' => 'corrective',
        'section_kinds' => ['site'],
    ]);

    $this->get(route('task.list'))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('task/List')
            ->where('statuses.draft', 'Draft')
            ->where('statuses.published', 'Published')
            ->where('taskTypes.preventive', 'Preventive'));

    $this->getJson(route('task.data'))
        ->assertSuccessful()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.form.status', 'published')
        ->assertJsonPath('data.1.form.status', 'draft');

    $this->getJson(route('task.data', ['status' => 'published', 'task_type' => 'preventive']))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Climb')
        ->assertJsonPath('data.0.task_type', 'preventive');

    $this->getJson(route('task.data', ['status' => 'draft']))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Repair');

    $this->getJson(route('task.data', ['status' => 'published', 'task_type' => 'corrective']))
        ->assertSuccessful()
        ->assertJsonCount(0, 'data');
});

test('a photos field keeps an explicit minimum and maximum', function () {
    $definition = FormDefinition::blank();
    $definition['sections'][0]['pages'][0]['blocks'] = [
        [
            'id' => (string) Str::uuid(),
            'type' => 'photo',
            'label' => 'One',
            'config' => ['required' => false],
            'reportStyle' => ['textSize' => 'base', 'width' => 'full', 'tone' => 'default'],
        ],
        [
            'id' => (string) Str::uuid(),
            'type' => 'photos',
            'label' => 'Several',
            'config' => ['min' => 0, 'max' => 4],
            'reportStyle' => ['textSize' => 'base', 'width' => 'full', 'tone' => 'default'],
        ],
    ];

    $blocks = FormDefinition::normalize($definition)['sections'][0]['pages'][0]['blocks'];

    expect($blocks[0]['type'])->toBe('photos')
        ->and($blocks[0]['config']['min'])->toBe(0)
        ->and($blocks[0]['config']['max'])->toBe(1)
        ->and($blocks[1]['config']['min'])->toBe(0)
        ->and($blocks[1]['config']['max'])->toBe(4)
        ->and($blocks[1]['config'])->not->toHaveKey('multiple');
});

test('a task field keeps a placeholder, description, and tooltip where they apply', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['form.view', 'form.edit']);
    $this->actingAs($user);

    $this->post(route('task.start'), [
        'name' => 'Climb',
        'task_type' => 'preventive',
    ])->assertRedirect();
    $task = TaskTemplate::query()->first();
    $built = taskBuilderDocument([
        ['type' => 'text', 'label' => 'Serial', 'config' => [
            'placeholder' => '  e.g. SN-100  ',
            'description' => ' On the nameplate ',
            'tooltip' => ' Look under the barcode ',
            'required' => true,
        ]],
        ['type' => 'boolean', 'label' => 'Locked', 'config' => [
            'placeholder' => 'Ignored',
            'description' => 'Confirm the cabinet is locked',
            'tooltip' => 'Includes the padlock',
        ]],
        ['type' => 'select', 'label' => 'Band', 'config' => [
            'style' => 'radio',
            'multiple' => false,
            'options' => ['700', '850'],
            'placeholder' => 'Pick one',
            'description' => 'Radio band',
        ]],
        ['type' => 'select', 'label' => 'Vendor', 'config' => [
            'style' => 'select',
            'multiple' => false,
            'options' => ['Nokia', 'Ericsson'],
            'placeholder' => 'Choose a vendor',
        ]],
        ['type' => 'date', 'label' => 'Inspected', 'config' => [
            'placeholder' => 'Today',
            'tooltip' => 'The site visit date',
        ]],
    ]);
    $blocks = $built['definition']['sections'][0]['pages'][0]['blocks'];

    expect($blocks[0]['config']['placeholder'])->toBe('e.g. SN-100')
        ->and($blocks[0]['config']['description'])->toBe('On the nameplate')
        ->and($blocks[0]['config']['tooltip'])->toBe('Look under the barcode')
        ->and($blocks[1]['config'])->not->toHaveKey('placeholder')
        ->and($blocks[1]['config']['description'])->toBe('Confirm the cabinet is locked')
        ->and($blocks[1]['config']['tooltip'])->toBe('Includes the padlock')
        ->and($blocks[2]['config'])->not->toHaveKey('placeholder')
        ->and($blocks[2]['config']['description'])->toBe('Radio band')
        ->and($blocks[3]['config']['placeholder'])->toBe('Choose a vendor')
        ->and($blocks[4]['config'])->not->toHaveKey('placeholder')
        ->and($blocks[4]['config']['tooltip'])->toBe('The site visit date');

    $this->put(route('task.builder', $task), [
        'name' => 'Climb',
        'task_type' => 'preventive',
        'definition' => $built['definition'],
        'placement' => $built['placement'],
    ])->assertRedirect(route('task.edit', $task));

    $saved = $task->form()->first()->definition['sections'][0]['pages'][0]['blocks'];
    expect($saved[0]['config']['placeholder'])->toBe('e.g. SN-100')
        ->and($saved[0]['config']['description'])->toBe('On the nameplate')
        ->and($saved[3]['config']['placeholder'])->toBe('Choose a vendor')
        ->and($saved[4]['config'])->not->toHaveKey('placeholder');

    $built['definition']['sections'][0]['pages'][0]['blocks'][0]['config']['tooltip'] = str_repeat('a', 300);
    $built['definition']['sections'][0]['pages'][0]['blocks'][0]['config']['description'] = str_repeat('b', 1200);
    $this->put(route('task.builder', $task), [
        'name' => 'Climb',
        'task_type' => 'preventive',
        'definition' => $built['definition'],
        'placement' => $built['placement'],
    ])->assertRedirect(route('task.edit', $task));

    $trimmed = $task->form()->first()->definition['sections'][0]['pages'][0]['blocks'][0]['config'];
    expect(mb_strlen($trimmed['tooltip']))->toBe(255)
        ->and(mb_strlen($trimmed['description']))->toBe(1000)
        ->and($trimmed['placeholder'])->toBe('e.g. SN-100')
        ->and($trimmed['required'])->toBeTrue();
});

test('report rows follow a saved arrangement and otherwise pack by width', function () {
    $half = ['id' => 'a', 'reportStyle' => FormDefinition::reportStyle(['width' => 'half'])];
    $third = ['id' => 'b', 'reportStyle' => FormDefinition::reportStyle(['width' => 'third'])];
    $full = ['id' => 'c', 'reportStyle' => FormDefinition::reportStyle(['width' => 'full'])];
    $narrow = ['id' => 'd', 'reportStyle' => FormDefinition::reportStyle(['width' => 40])];

    $packed = FormDefinition::reportRows([$half, $third, $full, $narrow]);

    expect($packed)->toHaveCount(3)
        ->and(collect($packed[0]['blocks'])->pluck('id')->all())->toBe(['a', 'b'])
        ->and($packed[0]['blocks'][0]['reportStyle']['width'])->toBe(50)
        ->and($packed[0]['blocks'][1]['reportStyle']['width'])->toBe(33)
        ->and(collect($packed[1]['blocks'])->pluck('id')->all())->toBe(['c'])
        ->and(collect($packed[2]['blocks'])->pluck('id')->all())->toBe(['d'])
        ->and($packed[2]['blocks'][0]['reportStyle']['width'])->toBe(40);

    $rowId = (string) Str::uuid();
    $explicit = FormDefinition::reportRows([$full, $half], [
        ['id' => $rowId, 'fields' => ['c', 'a']],
    ]);

    expect($explicit)->toHaveCount(1)
        ->and($explicit[0]['id'])->toBe($rowId)
        ->and(collect($explicit[0]['blocks'])->pluck('id')->all())->toBe(['c', 'a']);
});

test('report sections keep a contents choice and nest a subsection', function () {
    $top = ['id' => (string) Str::uuid(), 'reportStyle' => FormDefinition::reportStyle(['width' => 'full'])];
    $nested = ['id' => (string) Str::uuid(), 'reportStyle' => FormDefinition::reportStyle(['width' => 'half'])];
    $deep = ['id' => (string) Str::uuid(), 'reportStyle' => FormDefinition::reportStyle(['width' => 'full'])];
    $extra = ['id' => (string) Str::uuid(), 'reportStyle' => FormDefinition::reportStyle(['width' => 'full'])];
    $sectionId = (string) Str::uuid();
    $childId = (string) Str::uuid();
    $grandchildId = (string) Str::uuid();
    $rowId = (string) Str::uuid();
    $childRow = (string) Str::uuid();
    $grandchildRow = (string) Str::uuid();

    $outline = FormDefinition::reportOutline([$extra, $top, $nested, $deep], [
        [
            'id' => $sectionId,
            'title' => 'Condition',
            'toc' => true,
            'rows' => [['id' => $rowId, 'fields' => [$top['id']]]],
            'sections' => [[
                'id' => $childId,
                'title' => 'Photos',
                'toc' => 'false',
                'rows' => [['id' => $childRow, 'fields' => [$nested['id']]]],
                'sections' => [[
                    'id' => $grandchildId,
                    'title' => 'Detail',
                    'toc' => true,
                    'rows' => [['id' => $grandchildRow, 'fields' => [$deep['id']]]],
                ]],
            ]],
        ],
    ], [], 'Site');

    expect($outline)->toHaveCount(1)
        ->and($outline[0]['id'])->toBe($sectionId)
        ->and($outline[0]['title'])->toBe('Condition')
        ->and($outline[0]['toc'])->toBeTrue()
        ->and($outline[0]['rows'][0]['id'])->toBe($rowId)
        ->and($outline[0]['rows'][0]['blocks'][0]['id'])->toBe($top['id'])
        ->and($outline[0]['rows'][1]['blocks'][0]['id'])->toBe($extra['id'])
        ->and($outline[0]['sections'][0]['id'])->toBe($childId)
        ->and($outline[0]['sections'][0]['title'])->toBe('Photos')
        ->and($outline[0]['sections'][0]['toc'])->toBeFalse()
        ->and($outline[0]['sections'][0]['rows'][0]['blocks'][0]['id'])->toBe($nested['id'])
        ->and($outline[0]['sections'][0]['sections'][0]['id'])->toBe($grandchildId)
        ->and($outline[0]['sections'][0]['sections'][0]['title'])->toBe('Detail')
        ->and($outline[0]['sections'][0]['sections'][0]['toc'])->toBeTrue()
        ->and($outline[0]['sections'][0]['sections'][0]['rows'][0]['blocks'][0]['id'])->toBe($deep['id'])
        ->and($outline[0]['sections'][0]['sections'][0]['sections'])->toBe([]);

    $fallback = FormDefinition::reportOutline([$top], [], [], 'Site');

    expect($fallback)->toHaveCount(1)
        ->and($fallback[0]['title'])->toBe('Site')
        ->and($fallback[0]['toc'])->toBeTrue()
        ->and($fallback[0]['sections'])->toBe([])
        ->and($fallback[0]['rows'][0]['blocks'][0]['id'])->toBe($top['id']);
});

test('a task report layout stores sections and subsections', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['form.view', 'form.edit']);
    $this->actingAs($user);

    $this->post(route('task.start'), [
        'name' => 'Outline',
        'task_type' => 'preventive',
    ])->assertRedirect();

    $task = TaskTemplate::query()->first();
    $definition = FormDefinition::blank();
    $sectionId = $definition['sections'][0]['id'];
    $groupId = (string) Str::uuid();
    $childId = (string) Str::uuid();

    $this->put(route('task.builder', $task), [
        'name' => 'Outline',
        'task_type' => 'preventive',
        'definition' => $definition,
        'placement' => [
            'sections' => [[
                'id' => $sectionId,
                'order' => [],
                'rows' => [],
                'styles' => [],
                'groups' => [[
                    'id' => $groupId,
                    'title' => 'Condition',
                    'toc' => false,
                    'rows' => [],
                    'sections' => [[
                        'id' => $childId,
                        'title' => 'Bolts',
                        'toc' => true,
                        'rows' => [],
                    ]],
                ]],
            ]],
        ],
    ])->assertRedirect();

    $task->refresh();
    $group = $task->placement['sections'][0]['groups'][0];

    expect($group['id'])->toBe($groupId)
        ->and($group['title'])->toBe('Condition')
        ->and($group['toc'])->toBeFalse()
        ->and($group['sections'][0]['id'])->toBe($childId)
        ->and($group['sections'][0]['title'])->toBe('Bolts')
        ->and($group['sections'][0]['toc'])->toBeTrue();
});

test('a task report can place fields in a row and arrange labels and photos', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['form.view', 'form.edit']);
    $this->actingAs($user);

    $this->post(route('task.start'), [
        'name' => 'Photos',
        'task_type' => 'preventive',
    ])->assertRedirect();

    $task = TaskTemplate::query()->first();
    $definition = FormDefinition::blank();
    $nameId = (string) Str::uuid();
    $photoId = (string) Str::uuid();
    $sectionId = $definition['sections'][0]['id'];
    $definition['sections'][0]['reportOrder'] = [$nameId, $photoId];
    $definition['sections'][0]['pages'][0]['blocks'] = [
        [
            'id' => $nameId,
            'type' => 'text',
            'label' => 'Name',
            'config' => [],
            'reportStyle' => [
                'textSize' => 'base',
                'width' => 'third',
                'tone' => 'default',
                'label' => 'left',
                'align' => 'center',
                'photoLayout' => 'flow',
                'photoColumns' => 3,
            ],
        ],
        [
            'id' => $photoId,
            'type' => 'photo_set',
            'label' => 'Photos',
            'config' => ['multiple' => true],
            'reportStyle' => [
                'textSize' => 'sm',
                'width' => 'half',
                'tone' => 'default',
                'label' => 'none',
                'align' => 'right',
                'photoLayout' => 'grid',
                'photoColumns' => 4,
            ],
        ],
    ];

    $this->put(route('task.builder', $task), [
        'name' => 'Photos',
        'task_type' => 'preventive',
        'definition' => $definition,
        'placement' => [
            'sections' => [[
                'id' => $sectionId,
                'order' => [$photoId, $nameId],
                'styles' => [
                    $nameId => ['width' => 'third', 'label' => 'left', 'align' => 'center', 'textSize' => 'base', 'tone' => 'default'],
                    $photoId => ['width' => 'half', 'label' => 'none', 'align' => 'right', 'photoLayout' => 'grid', 'photoColumns' => 4, 'textSize' => 'sm', 'tone' => 'default'],
                ],
            ]],
        ],
    ])->assertRedirect();

    $task->refresh()->load('form');
    $styles = collect($task->form->definition['sections'][0]['pages'][0]['blocks'])->keyBy('id');

    expect($styles[$photoId]['type'])->toBe('photos')
        ->and($styles[$photoId]['config']['min'])->toBe(1)
        ->and($styles[$photoId]['config']['max'])->toBe(1)
        ->and($styles[$photoId]['config']['orientation'])->toBe('landscape')
        ->and($styles[$nameId]['reportStyle'])->toMatchArray([
            'width' => 33,
            'label' => 'left',
            'align' => 'center',
            'photoLayout' => 'flow',
            'photoColumns' => 3,
        ])->and($styles[$photoId]['reportStyle'])->toMatchArray([
            'width' => 50,
            'label' => 'none',
            'align' => 'right',
            'photoLayout' => 'grid',
            'photoColumns' => 4,
        ])->and($task->placement['sections'][0]['styles'][$photoId]['photoLayout'])->toBe('grid')
        ->and(FormDefinition::reportStyle($task->placement['sections'][0]['styles'][$nameId]))->toMatchArray([
            'width' => 33,
            'label' => 'left',
            'align' => 'center',
            'photoLayout' => 'flow',
            'photoColumns' => 1,
        ])
        ->and(FormDefinition::reportStyle([]))->toMatchArray(['align' => 'left']);

    $definition['sections'][0]['pages'][0]['blocks'][0]['reportStyle']['label'] = 'bottom';
    $this->put(route('task.builder', $task), [
        'name' => 'Photos',
        'task_type' => 'preventive',
        'definition' => $definition,
        'placement' => $task->placement,
    ])->assertSessionHasErrors('definition.sections.0.pages.0.blocks.0.reportStyle.label');

    $definition['sections'][0]['pages'][0]['blocks'][0]['reportStyle']['label'] = 'left';
    $definition['sections'][0]['pages'][0]['blocks'][0]['reportStyle']['align'] = 'middle';
    $this->put(route('task.builder', $task), [
        'name' => 'Photos',
        'task_type' => 'preventive',
        'definition' => $definition,
        'placement' => $task->placement,
    ])->assertSessionHasErrors('definition.sections.0.pages.0.blocks.0.reportStyle.align');

    $definition['sections'][0]['pages'][0]['blocks'][0]['reportStyle']['align'] = 'center';
    $definition['sections'][0]['pages'][0]['blocks'][0]['reportStyle']['width'] = 'wide';
    $this->put(route('task.builder', $task), [
        'name' => 'Photos',
        'task_type' => 'preventive',
        'definition' => $definition,
        'placement' => $task->placement,
    ])->assertSessionHasErrors('definition.sections.0.pages.0.blocks.0.reportStyle.width');

    $definition['sections'][0]['pages'][0]['blocks'][0]['reportStyle']['width'] = 40;
    $definition['sections'][0]['pages'][0]['blocks'][1]['reportStyle']['photoColumns'] = 5;
    $this->put(route('task.builder', $task), [
        'name' => 'Photos',
        'task_type' => 'preventive',
        'definition' => $definition,
        'placement' => $task->placement,
    ])->assertSessionHasErrors('definition.sections.0.pages.0.blocks.1.reportStyle.photoColumns');

    expect(FormDefinition::reportStyle(['photoColumns' => 1])['photoColumns'])->toBe(1)
        ->and(FormDefinition::reportStyle([])['photoColumns'])->toBe(1)
        ->and(FormDefinition::reportStyle([])['photoRatio'])->toBe('1:1')
        ->and(FormDefinition::reportStyle([])['flow'])->toBeNull()
        ->and(FormDefinition::normalizePhotoConfig(['orientation' => 'portrait'])['orientation'])->toBe('portrait')
        ->and(FormDefinition::normalizePhotoConfig(['orientation' => 'square'])['orientation'])->toBe('landscape');

    $flowId = (string) Str::uuid();
    expect(FormDefinition::reportStyle(['photoRatio' => '3:4', 'flow' => $flowId]))->toMatchArray([
        'photoRatio' => '3:4',
        'flow' => $flowId,
    ]);

    $definition['sections'][0]['pages'][0]['blocks'][1]['reportStyle']['photoColumns'] = 4;
    $definition['sections'][0]['pages'][0]['blocks'][1]['reportStyle']['photoRatio'] = '5:4';
    $this->put(route('task.builder', $task), [
        'name' => 'Photos',
        'task_type' => 'preventive',
        'definition' => $definition,
        'placement' => $task->placement,
    ])->assertSessionHasErrors('definition.sections.0.pages.0.blocks.1.reportStyle.photoRatio');
});

/**
 * @param  list<array{type: string, label: string, config: array<string, mixed>}>  $fields
 * @return array{definition: array<string, mixed>, placement: array<string, mixed>, phoneId: ?string, distanceId: ?string, issuesId: ?string}
 */
function taskBuilderDocument(array $fields): array
{
    $definition = FormDefinition::blank();
    $ids = [];
    foreach ($fields as $field) {
        $id = (string) Str::uuid();
        $ids[$field['type']] = $id;
        $definition['sections'][0]['pages'][0]['blocks'][] = [
            'id' => $id,
            'type' => $field['type'],
            'label' => $field['label'],
            'config' => $field['config'],
            'reportStyle' => ['textSize' => 'base', 'width' => 'full', 'tone' => 'default'],
        ];
    }

    $definition = FormDefinition::normalize($definition);
    $sectionId = $definition['sections'][0]['id'];
    $order = array_values(array_filter([
        $ids['distance'] ?? null,
        $ids['phone'] ?? null,
        $ids['issues'] ?? null,
        $ids['text'] ?? null,
    ]));

    return [
        'definition' => $definition,
        'placement' => [
            'sections' => [[
                'id' => $sectionId,
                'order' => $order,
                'styles' => isset($ids['distance']) ? [
                    $ids['distance'] => ['width' => 'half', 'textSize' => 'lg', 'tone' => 'accent'],
                ] : [],
            ]],
        ],
        'phoneId' => $ids['phone'] ?? null,
        'distanceId' => $ids['distance'] ?? null,
        'issuesId' => $ids['issues'] ?? null,
    ];
}
