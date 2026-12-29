<?php

use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Media;
use App\Models\Role;
use App\Models\Site;
use App\Services\JobReportPdf;
use App\Support\FormDefinition;
use App\Support\ReportFormatDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('saving a report format keeps the front page photo choice', function () {
    [$user, $contractor] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['form.view', 'form.edit']);
    $this->actingAs($user);

    $this->post(route('report-format.create'))->assertRedirect();
    $format = $contractor->reportFormats()->first();

    $this->put(route('report-format.update', $format), [
        'name' => 'Cover photo format',
        'definition' => array_replace_recursive(ReportFormatDefinition::blank(), [
            'front_page_enabled' => true,
            'front_page' => '{{generated_date_time}} {{site_name}}',
            'front_page_photo' => true,
            'cover_title' => 'Fault Recovery',
            'header' => '{{generated_date_time}}',
            'footer' => '{{generated_date}}',
        ]),
    ])->assertRedirect(route('report-format.edit', $format));

    $saved = $format->fresh()->chrome();

    expect($saved['front_page_photo'])->toBeTrue()
        ->and($saved['front_page'])->toBe('{{generated_date_time}} {{site_name}}');

    $this->get(route('report-format.edit', $format))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('report-format/Edit')
            ->where('format.definition.front_page_photo', true)
            ->where('format.definition.front_page', '{{generated_date_time}} {{site_name}}'));
});

test('a report uses the first task photo as the front page background', function () {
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

    $photoId = (string) Str::uuid();
    $definition = FormDefinition::blank();
    $definition['sections'][0]['pages'][0]['blocks'][] = [
        'id' => $photoId,
        'type' => 'photos',
        'label' => 'Tower photos',
        'config' => ['min' => 0, 'max' => 3],
        'reportStyle' => ['textSize' => 'base', 'width' => 'full', 'tone' => 'default'],
    ];
    $form = $contractor->forms()->create([
        'name' => 'Photo cover form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize($definition),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Photo climb',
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

    $upload = $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'original_name' => 'tower.jpg',
    ])->assertOk();

    $media = Media::query()->find($upload->json('media_id'));
    Storage::disk('s3')->put($media->path, (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

    $this->putJson(route('job.answer', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'value' => ['media_ids' => [$media->id]],
    ])->assertOk();

    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Report')
            ->where('reports.0.format.front_page_photo', true)
            ->where('reports.0.cover_photo', fn ($url) => is_string($url) && $url !== ''));

    $document = app(JobReportPdf::class)->document($job->fresh(), $task);
    $html = view('reports.job-pdf', $document)->render();

    expect($document['cover_photo'])->toStartWith('data:image')
        ->and($html)->toContain('front-page-photo')
        ->and($html)->toContain($document['cover_photo']);
});
