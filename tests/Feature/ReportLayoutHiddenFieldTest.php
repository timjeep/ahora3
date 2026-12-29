<?php

use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Media;
use App\Models\Role;
use App\Models\Site;
use App\Services\JobReportBuilder;
use App\Support\FormDefinition;
use App\Support\ReportFormatDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('a field can be left off the report and brought back', function () {
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view',
    ]);
    $this->actingAs($user);

    $nameId = (string) Str::uuid();
    $noteId = (string) Str::uuid();
    $definition = FormDefinition::blank();
    $sectionId = $definition['sections'][0]['id'];
    $definition['sections'][0]['pages'][0]['blocks'] = [
        [
            'id' => $nameId,
            'type' => 'text',
            'label' => 'Site contact',
            'config' => [],
        ],
        [
            'id' => $noteId,
            'type' => 'text',
            'label' => 'Internal note',
            'config' => [],
        ],
    ];
    $form = $contractor->forms()->create([
        'name' => 'Hidden field form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize($definition),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Hidden field climb',
        'section_kinds' => ['site'],
    ]);

    $this->put(route('task.builder', $task), [
        'name' => 'Hidden field climb',
        'task_type' => 'preventive',
        'definition' => $form->fresh()->definition,
        'placement' => [
            'sections' => [[
                'id' => $sectionId,
                'order' => [$nameId],
                'rows' => [['id' => (string) Str::uuid(), 'fields' => [$nameId]]],
                'hidden' => [$noteId],
                'styles' => [],
            ]],
        ],
        'apply_to' => 'new',
    ])->assertRedirect(route('task.edit', $task));

    expect($task->fresh()->placement['sections'][0]['hidden'])->toBe([$noteId])
        ->and($task->fresh()->placement['sections'][0]['order'])->toBe([$nameId]);

    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'AB011',
        'name' => 'Abaco Headend',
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
        'placement' => $task->fresh()->placement,
    ]);
    $job->answers()->create([
        'block_id' => $nameId,
        'section_kind' => 'site',
        'value' => ['text' => 'Pat'],
    ]);
    $job->answers()->create([
        'block_id' => $noteId,
        'section_kind' => 'site',
        'value' => ['text' => 'Do not print'],
    ]);

    $hidden = app(JobReportBuilder::class)->present($job->fresh(), $task->fresh());
    $hiddenIds = collect($hidden[0]['instances'][0]['blocks'])->pluck('id');

    expect($hiddenIds)->toContain($nameId)
        ->and($hiddenIds)->not->toContain($noteId);

    $this->put(route('task.builder', $task), [
        'name' => 'Hidden field climb',
        'task_type' => 'preventive',
        'definition' => $form->fresh()->definition,
        'placement' => [
            'sections' => [[
                'id' => $sectionId,
                'order' => [$nameId, $noteId],
                'rows' => [
                    ['id' => (string) Str::uuid(), 'fields' => [$nameId]],
                    ['id' => (string) Str::uuid(), 'fields' => [$noteId]],
                ],
                'hidden' => [],
                'styles' => [],
            ]],
        ],
        'apply_to' => 'all',
    ])->assertRedirect(route('task.edit', $task));

    $job->taskTemplates()->updateExistingPivot($task->id, [
        'placement' => $task->fresh()->placement,
    ]);

    $shown = app(JobReportBuilder::class)->present($job->fresh(), $task->fresh());
    $shownIds = collect($shown[0]['instances'][0]['blocks'])->pluck('id');

    expect($shownIds)->toContain($nameId)
        ->and($shownIds)->toContain($noteId);
});

test('a hidden front page photo still covers the report', function () {
    Storage::fake('s3');
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view',
    ]);
    $this->actingAs($user);

    $format = $contractor->reportFormats()->create([
        'name' => 'Cover only format',
        'definition' => ReportFormatDefinition::normalize([
            'front_page_enabled' => true,
            'front_page' => '{{site_name}}',
            'front_page_photo' => false,
            'cover_title' => 'Fault Recovery',
        ]),
    ]);

    $coverId = (string) Str::uuid();
    $noteId = (string) Str::uuid();
    $definition = FormDefinition::blank();
    $sectionId = $definition['sections'][0]['id'];
    $definition['sections'][0]['pages'][0]['blocks'] = [
        [
            'id' => $coverId,
            'type' => 'photos',
            'label' => 'Tower',
            'config' => ['min' => 0, 'max' => 1, 'frontPage' => true],
        ],
        [
            'id' => $noteId,
            'type' => 'text',
            'label' => 'Notes',
            'config' => [],
        ],
    ];
    $form = $contractor->forms()->create([
        'name' => 'Cover only form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize($definition),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Cover only climb',
        'section_kinds' => ['site'],
        'report_format_id' => $format->id,
        'placement' => [
            'sections' => [[
                'id' => $sectionId,
                'order' => [$noteId],
                'hidden' => [$coverId],
            ]],
        ],
    ]);
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'AB011',
        'name' => 'Abaco Headend',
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
        'report_format_id' => $format->id,
        'report_format_definition' => $format->chrome(),
        'placement' => $task->placement,
    ]);
    $job->assignees()->attach($user->id);

    $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $upload = $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $coverId,
        'section_kind' => 'site',
        'original_name' => 'tower.png',
    ])->assertOk();
    $media = Media::query()->find($upload->json('media_id'));
    Storage::disk('s3')->put($media->path, $png);
    $this->putJson(route('job.answer', $job), [
        'block_id' => $coverId,
        'section_kind' => 'site',
        'value' => ['media_ids' => [$media->id]],
    ])->assertOk();
    $this->putJson(route('job.answer', $job), [
        'block_id' => $noteId,
        'section_kind' => 'site',
        'value' => ['text' => 'Ready'],
    ])->assertOk();

    $sections = app(JobReportBuilder::class)->present($job->fresh(), $task->fresh());
    $blockIds = collect($sections[0]['instances'][0]['blocks'])->pluck('id');
    $cover = app(JobReportBuilder::class)->coverPhotoForFormat($format->definition, $sections);

    expect($blockIds)->toContain($noteId)
        ->and($blockIds)->not->toContain($coverId)
        ->and($cover['id'] ?? null)->toBe($media->id);

    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Report')
            ->where('reports.0.cover_photo', fn ($url) => is_string($url) && str_contains($url, $media->id)));
});
