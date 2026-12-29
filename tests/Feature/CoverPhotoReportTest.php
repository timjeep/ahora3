<?php

use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Media;
use App\Models\Role;
use App\Models\Site;
use App\Services\JobReportPdf;
use App\Services\TowerCoverAnalyzer;
use App\Support\FormDefinition;
use App\Support\ReportFormatDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('a report cover uses the prepared tower photo when analysis finds the tower', function () {
    Storage::fake('s3');
    Storage::fake(config('media.report_disk'));
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view',
    ]);
    $this->actingAs($user);

    $this->mock(TowerCoverAnalyzer::class, function ($mock): void {
        $mock->shouldReceive('analyze')->andReturn([
            'found' => true,
            'bbox' => ['x' => 0.1, 'y' => 0.05, 'w' => 0.2, 'h' => 0.9],
            'tilt_degrees' => 0.0,
        ]);
    });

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
    $image = imagecreatetruecolor(400, 220);
    $sky = imagecolorallocate($image, 120, 170, 220);
    $steel = imagecolorallocate($image, 40, 40, 40);
    imagefilledrectangle($image, 0, 0, 399, 219, $sky);
    imagefilledrectangle($image, 48, 12, 78, 208, $steel);
    ob_start();
    imagepng($image);
    $png = ob_get_clean();
    imagedestroy($image);
    Storage::disk('s3')->put($media->path, $png);

    $this->putJson(route('job.answer', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'value' => ['media_ids' => [$media->id]],
    ])->assertOk();

    $document = app(JobReportPdf::class)->document($job->fresh(), $task);
    $media->refresh()->load('versions');
    $coverPath = $media->sizePath(Media::SIZE_COVER);

    expect($document['cover_photo'])->toStartWith('data:image/jpeg')
        ->and($coverPath)->toBe($media->id.'/v1/cover.jpg');
    Storage::disk('s3')->assertExists($coverPath);

    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Report')
            ->where('reports.0.cover_photo', fn ($url) => is_string($url) && $url !== ''));
});

test('a report cover keeps the original photo when no tower is found', function () {
    Storage::fake('s3');
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view',
    ]);
    $this->actingAs($user);

    $this->mock(TowerCoverAnalyzer::class, function ($mock): void {
        $mock->shouldReceive('analyze')->andReturn([
            'found' => false,
            'bbox' => null,
            'tilt_degrees' => 0.0,
        ]);
    });

    $format = $contractor->reportFormats()->create([
        'name' => 'Photo cover',
        'definition' => ReportFormatDefinition::normalize([
            'front_page_enabled' => true,
            'front_page' => '{{site_name}}',
            'front_page_photo' => true,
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

    $document = app(JobReportPdf::class)->document($job->fresh(), $task);

    expect($document['cover_photo'])->toStartWith('data:image')
        ->and($media->fresh()->currentVersion()?->cover_path)->toBeNull();
});
