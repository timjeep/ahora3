<?php

use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Role;
use App\Models\Site;
use App\Support\FormDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('the fill page includes required flags and photo minimums', function () {
    [$manager, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do',
    ]);

    $requiredId = (string) Str::uuid();
    $optionalId = (string) Str::uuid();
    $photoId = (string) Str::uuid();
    $definition = FormDefinition::blank();
    $definition['sections'][0]['pages'][0]['title'] = 'Site details';
    $definition['sections'][0]['pages'][0]['blocks'][] = [
        'id' => $requiredId,
        'type' => 'text',
        'label' => 'Site name',
        'config' => ['required' => true],
        'reportStyle' => ['textSize' => 'base', 'width' => 'full', 'tone' => 'default'],
    ];
    $definition['sections'][0]['pages'][] = [
        'id' => (string) Str::uuid(),
        'title' => 'Photos',
        'blocks' => [
            [
                'id' => $optionalId,
                'type' => 'text',
                'label' => 'Notes',
                'config' => ['required' => false],
                'reportStyle' => ['textSize' => 'base', 'width' => 'full', 'tone' => 'default'],
            ],
            [
                'id' => $photoId,
                'type' => 'photos',
                'label' => 'Tower photos',
                'config' => ['min' => 2, 'max' => 3],
                'reportStyle' => ['textSize' => 'base', 'width' => 'full', 'tone' => 'default'],
            ],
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
        'identifier' => 'SITE-REQ',
        'name' => 'Required tower',
    ]);
    $job = $contractor->fieldJobs()->create([
        'name' => 'Required visit',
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
            ->has('sections.0.pages', 2)
            ->where('sections.0.pages.0.title', 'Site details')
            ->where('sections.0.pages.0.blocks.0.id', $requiredId)
            ->where('sections.0.pages.0.blocks.0.config.required', true)
            ->where('sections.0.pages.1.title', 'Photos')
            ->where('sections.0.pages.1.blocks.0.config.required', false)
            ->where('sections.0.pages.1.blocks.1.config.min', 2)
            ->where('sections.0.pages.1.blocks.1.config.required', true));
});
