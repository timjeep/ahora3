<?php

use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Media;
use App\Models\Role;
use App\Models\Site;
use App\Models\TaskTemplate;
use App\Services\JobReportBuilder;
use App\Services\JobReportPdf;
use App\Support\FormDefinition;
use App\Support\ReportFormatDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('saving a task keeps only one front page photo field', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['form.view', 'form.edit']);
    $this->actingAs($user);

    $this->post(route('task.start'), [
        'name' => 'Cover climb',
        'task_type' => 'preventive',
    ])->assertRedirect();
    $task = TaskTemplate::query()->first();

    $firstId = (string) Str::uuid();
    $secondId = (string) Str::uuid();
    $definition = FormDefinition::blank();
    $definition['sections'][0]['pages'][0]['blocks'] = [
        [
            'id' => $firstId,
            'type' => 'photos',
            'label' => 'Site photos',
            'config' => ['min' => 0, 'max' => 2, 'frontPage' => true],
        ],
        [
            'id' => $secondId,
            'type' => 'photos',
            'label' => 'Tower photos',
            'config' => ['min' => 0, 'max' => 3, 'frontPage' => true],
        ],
    ];

    $this->put(route('task.builder', $task), [
        'name' => 'Cover climb',
        'task_type' => 'preventive',
        'definition' => $definition,
    ])->assertRedirect();

    $blocks = collect($task->fresh()->form->definition['sections'][0]['pages'][0]['blocks'])->keyBy('id');

    expect($blocks[$firstId]['config']['frontPage'])->toBeTrue()
        ->and($blocks[$secondId]['config']['frontPage'])->toBeFalse();
});

test('a report uses the first photo from the front page field', function () {
    Storage::fake('s3');
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view',
    ]);
    $this->actingAs($user);

    $format = $contractor->reportFormats()->create([
        'name' => 'Photo cover',
        'definition' => ReportFormatDefinition::normalize([
            'front_page_enabled' => true,
            'front_page' => '{{site_name}}',
            'front_page_photo' => true,
            'cover_title' => 'Fault Recovery',
        ]),
    ]);

    $otherId = (string) Str::uuid();
    $coverId = (string) Str::uuid();
    $definition = FormDefinition::blank();
    $definition['sections'][0]['pages'][0]['blocks'] = [
        [
            'id' => $otherId,
            'type' => 'photos',
            'label' => 'Other photos',
            'config' => ['min' => 0, 'max' => 1],
        ],
        [
            'id' => $coverId,
            'type' => 'photos',
            'label' => 'Cover photos',
            'config' => ['min' => 0, 'max' => 3, 'frontPage' => true],
        ],
    ];
    $form = $contractor->forms()->create([
        'name' => 'Cover photo form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize($definition),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Cover climb',
        'section_kinds' => ['site'],
        'report_format_id' => $format->id,
    ]);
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
        'report_format_id' => $format->id,
        'report_format_definition' => $format->chrome(),
    ]);
    $job->assignees()->attach($user->id);

    $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

    $otherUpload = $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $otherId,
        'section_kind' => 'site',
        'original_name' => 'other.jpg',
    ])->assertOk();
    $otherMedia = Media::query()->find($otherUpload->json('media_id'));
    Storage::disk('s3')->put($otherMedia->path, $png);
    $this->putJson(route('job.answer', $job), [
        'block_id' => $otherId,
        'section_kind' => 'site',
        'value' => ['media_ids' => [$otherMedia->id]],
    ])->assertOk();

    $firstCover = $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $coverId,
        'section_kind' => 'site',
        'original_name' => 'cover-first.jpg',
    ])->assertOk();
    $firstCoverMedia = Media::query()->find($firstCover->json('media_id'));
    Storage::disk('s3')->put($firstCoverMedia->path, $png);

    $secondCover = $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $coverId,
        'section_kind' => 'site',
        'original_name' => 'cover-second.jpg',
    ])->assertOk();
    $secondCoverMedia = Media::query()->find($secondCover->json('media_id'));
    Storage::disk('s3')->put($secondCoverMedia->path, $png);

    $this->putJson(route('job.answer', $job), [
        'block_id' => $coverId,
        'section_kind' => 'site',
        'value' => ['media_ids' => [$firstCoverMedia->id, $secondCoverMedia->id]],
    ])->assertOk();

    $sections = app(JobReportBuilder::class)->present($job->fresh(), $task);
    $cover = app(JobReportBuilder::class)->coverPhoto($sections);

    expect($cover['id'] ?? null)->toBe($firstCoverMedia->id);

    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Report')
            ->where('reports.0.format.front_page_photo', true)
            ->where('reports.0.cover_photo', fn ($url) => is_string($url) && str_contains($url, $firstCoverMedia->id)));
});

test('a marked front page photo is used even when the format photo toggle is off', function () {
    Storage::fake('s3');
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view',
    ]);
    $this->actingAs($user);

    $format = $contractor->reportFormats()->create([
        'name' => 'Cover photo format',
        'definition' => ReportFormatDefinition::normalize([
            'front_page_enabled' => true,
            'front_page' => '{{site_name}}',
            'front_page_photo' => false,
            'cover_title' => 'Fault Recovery',
        ]),
    ]);

    $coverId = (string) Str::uuid();
    $definition = FormDefinition::blank();
    $definition['sections'][0]['pages'][0]['blocks'] = [
        [
            'id' => $coverId,
            'type' => 'photos',
            'label' => 'Site',
            'config' => ['min' => 0, 'max' => 1, 'frontPage' => true],
        ],
    ];
    $form = $contractor->forms()->create([
        'name' => 'Marked cover form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize($definition),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Cover climb',
        'section_kinds' => ['site'],
        'report_format_id' => $format->id,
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
    ]);
    $job->assignees()->attach($user->id);

    $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $upload = $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $coverId,
        'section_kind' => 'site',
        'original_name' => 'site.png',
    ])->assertOk();
    $media = Media::query()->find($upload->json('media_id'));
    Storage::disk('s3')->put($media->path, $png);
    $this->putJson(route('job.answer', $job), [
        'block_id' => $coverId,
        'section_kind' => 'site',
        'value' => ['media_ids' => [$media->id]],
    ])->assertOk();

    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Report')
            ->where('reports.0.format.front_page_photo', false)
            ->where('reports.0.cover_photo', fn ($url) => is_string($url) && str_contains($url, $media->id)));

    $document = app(JobReportPdf::class)->document($job->fresh(), $task);
    $pdf = app(JobReportPdf::class);
    $pdf->generateTask($job->fresh(), $task->id, true);
    $stored = $pdf->downloadMedia($job->fresh(), $task->id);
    $binary = Storage::disk($stored->disk)->get($stored->path);

    expect($document['cover_photo'])->toStartWith('data:image')
        ->and($binary)->toStartWith('%PDF')
        ->and($binary)->toContain('/Subtype /Image');
});
