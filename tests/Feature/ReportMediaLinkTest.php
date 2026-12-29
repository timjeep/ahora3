<?php

use App\Models\Answer;
use App\Models\FieldJob;
use App\Models\FieldJobTask;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Media;
use App\Models\Role;
use App\Models\Site;
use App\Models\TaskTemplate;
use App\Support\FormDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('photo uploads are stored on the photo disk', function () {
    Storage::fake(config('media.photo_disk'));
    [$user, $contractor] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['job.edit', 'job.do']);
    $this->actingAs($user);

    $this->post(route('media.store'), [
        'file' => UploadedFile::fake()->image('tower.jpg'),
        'purpose' => Media::PURPOSE_PHOTO,
    ])->assertOk()
        ->assertJsonPath('name', 'tower.jpg');

    $media = Media::query()->first();
    expect($media)->not->toBeNull()
        ->and($media->disk)->toBe(config('media.photo_disk'))
        ->and($media->path)->toStartWith($contractor->id.'/photos/');

    Storage::disk(config('media.photo_disk'))->assertExists($media->path);
});

test('report uploads are stored on the report disk', function () {
    Storage::fake(config('media.report_disk'));
    [$user, $contractor] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['job.edit', 'job.do']);
    $this->actingAs($user);

    $this->post(route('media.store'), [
        'file' => UploadedFile::fake()->create('visit.pdf', 20, 'application/pdf'),
        'purpose' => Media::PURPOSE_REPORT,
    ])->assertOk()
        ->assertJsonPath('name', 'visit.pdf');

    $media = Media::query()->first();
    expect($media)->not->toBeNull()
        ->and($media->disk)->toBe(config('media.report_disk'))
        ->and($media->path)->toStartWith($contractor->id.'/reports/');

    Storage::disk(config('media.report_disk'))->assertExists($media->path);
});

test('a generated report links photos to a stable original url', function () {
    Storage::fake('local');
    [$user, $contractor] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['job.edit', 'job.view', 'report.view']);
    $this->actingAs($user);

    [$job, $media] = reportJobWithPhoto($contractor, 'SITE-PHOTO');
    Storage::disk('local')->put($media->path, 'photo-bytes');

    $this->post(route('job.generate', $job))->assertRedirect(route('job.report', $job));

    $box = (object) ['url' => null];
    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('sections.0.instances.0.blocks.0.media.0.original_url', function (string $url) use ($box, $media): bool {
                $box->url = $url;

                return str_contains($url, '/media/'.$media->id.'/original')
                    && str_contains($url, 'r=');
            })
            ->where('sections.0.instances.0.blocks.0.media.0.url', fn (string $url): bool => str_contains($url, 'signature=')));

    $original = $box->url;
    parse_str((string) parse_url((string) $original, PHP_URL_QUERY), $query);
    $token = $query['r'];
    $job->refresh();

    expect($job->report_link_token)->toBe($token)
        ->and($job->report_link_token_hash)->toBe(hash('sha256', $token))
        ->and($job->getRawOriginal('report_link_token'))->not->toBe($token);

    auth()->logout();

    $this->get(route('media.original', $media))->assertNotFound();
    $this->get(route('media.original', ['media' => $media, 'r' => 'wrong-token']))->assertNotFound();
    $this->get(route('media.file', $media))->assertForbidden();

    $other = Media::query()->create([
        'contractor_id' => $contractor->id,
        'disk' => 'local',
        'path' => $contractor->id.'/photos/other.jpg',
        'mime' => 'image/jpeg',
        'original_name' => 'other.jpg',
        'purpose' => Media::PURPOSE_PHOTO,
    ]);
    $this->get(route('media.original', ['media' => $other, 'r' => $token]))->assertNotFound();

    $preview = $this->get(route('media.original', ['media' => $media, 'r' => $token]));
    $preview->assertRedirect();
    $this->get($preview->headers->get('Location'))
        ->assertOk()
        ->assertStreamedContent('photo-bytes');

    $this->actingAs($user);
    $this->post(route('job.generate', $job))->assertRedirect();
    $this->get(route('media.original', ['media' => $media, 'r' => $token]))->assertNotFound();
});

test('each task report keeps its own photo link token', function () {
    Storage::fake('local');
    [$user, $contractor] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['job.edit', 'job.view', 'report.view']);
    $this->actingAs($user);

    [$job, $media, $task, $version] = reportJobWithPhoto($contractor, 'SITE-TASK');
    $job->taskTemplates()->attach($task->id, [
        'form_version_id' => $version->id,
        'task_order' => 0,
    ]);
    Storage::disk('local')->put($media->path, 'task-photo');

    $this->post(route('job.generate', $job))->assertRedirect();

    $box = (object) ['url' => null];
    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('sections.0.instances.0.blocks.0.media.0.original_url', function (string $url) use ($box): bool {
                $box->url = $url;

                return str_contains($url, 'r=');
            }));

    parse_str((string) parse_url((string) $box->url, PHP_URL_QUERY), $query);
    $pivot = FieldJobTask::query()->where('field_job_id', $job->id)->first();

    expect($job->fresh()->report_link_token_hash)->toBeNull()
        ->and($pivot->report_link_token)->toBe($query['r'])
        ->and($pivot->report_link_token_hash)->toBe(hash('sha256', $query['r']))
        ->and($pivot->getRawOriginal('report_link_token'))->not->toBe($query['r']);

    $this->get(route('media.original', ['media' => $media, 'r' => $query['r']]))->assertRedirect();
});

test('s3 photos redirect to a short lived object url', function () {
    Storage::fake('s3');
    [$user, $contractor] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['job.edit', 'job.view', 'report.view']);
    $this->actingAs($user);

    [$job, $media] = reportJobWithPhoto($contractor, 'SITE-S3', 's3');

    $this->post(route('job.generate', $job))->assertRedirect();

    $box = (object) ['url' => null];
    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('sections.0.instances.0.blocks.0.media.0.original_url', function (string $url) use ($box): bool {
                $box->url = $url;

                return str_contains($url, 'r=');
            }));

    parse_str((string) parse_url((string) $box->url, PHP_URL_QUERY), $query);

    $this->get(route('media.original', ['media' => $media, 'r' => $query['r']]))
        ->assertRedirect()
        ->assertRedirectContains('expiration=');
});

test('a generated pdf links each photo to the private full size url', function () {
    Storage::fake('local');
    [$user, $contractor] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['job.edit', 'job.view', 'report.view']);
    $this->actingAs($user);

    [$job, $media] = reportJobWithPhoto($contractor, 'SITE-PDF-LINK');
    $image = imagecreatetruecolor(8, 8);
    ob_start();
    imagejpeg($image, null, 80);
    $jpeg = ob_get_clean();
    imagedestroy($image);
    Storage::disk('local')->put($media->path, $jpeg);

    $this->post(route('job.generate', $job))->assertRedirect(route('job.report', $job));

    $job->refresh();
    $pdf = $this->get(route('job.report-pdf', $job));
    $pdf->assertOk()->assertHeader('content-type', 'application/pdf');

    $binary = $pdf->streamedContent();
    expect($binary)->toContain('/media/'.$media->id.'/original')
        ->and($binary)->toContain('r='.$job->report_link_token);

    auth()->logout();
    $this->get(route('media.original', $media))->assertNotFound();
    $this->get(route('media.original', ['media' => $media, 'r' => $job->report_link_token]))->assertRedirect();
});

test('the report photo link opens the full size copy when it exists', function () {
    Storage::fake('local');
    [$user, $contractor] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['job.edit', 'job.view', 'report.view']);
    $this->actingAs($user);

    [$job, $media] = reportJobWithPhoto($contractor, 'SITE-FULL');
    Storage::disk('local')->put($media->path, 'original-bytes');
    Storage::disk('local')->put($media->sizePath(Media::SIZE_FULL), 'full-bytes');

    $this->post(route('job.generate', $job))->assertRedirect();
    $token = $job->fresh()->report_link_token;

    $preview = $this->get(route('media.original', ['media' => $media, 'r' => $token]));
    $preview->assertRedirect();
    $this->get($preview->headers->get('Location'))
        ->assertOk()
        ->assertStreamedContent('full-bytes');
});

/**
 * @return array{0: FieldJob, 1: Media, 2: TaskTemplate, 3: FormVersion}
 */
function reportJobWithPhoto($contractor, string $siteIdentifier, string $disk = 'local'): array
{
    $blockId = (string) Str::uuid();
    $definition = FormDefinition::blank();
    $definition['sections'][0]['pages'][0]['blocks'][] = [
        'id' => $blockId,
        'type' => 'photo',
        'label' => 'Tower photo',
        'config' => [],
        'reportStyle' => ['textSize' => 'base', 'width' => 'full', 'tone' => 'default'],
    ];

    $form = $contractor->forms()->create([
        'name' => 'Photo form',
        'status' => Form::STATUS_DRAFT,
        'definition' => $definition,
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Inspect',
        'section_kinds' => ['site'],
    ]);
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => $siteIdentifier,
        'name' => 'Tower',
    ]);
    $job = $contractor->fieldJobs()->create([
        'name' => 'Photo job',
        'site_id' => $site->id,
        'task_template_id' => $task->id,
        'form_version_id' => $version->id,
        'status' => FieldJob::STATUS_IN_PROGRESS,
    ]);
    $media = Media::query()->create([
        'contractor_id' => $contractor->id,
        'disk' => $disk,
        'path' => $contractor->id.'/photos/tower.jpg',
        'mime' => 'image/jpeg',
        'original_name' => 'tower.jpg',
        'purpose' => Media::PURPOSE_PHOTO,
    ]);
    Answer::query()->create([
        'field_job_id' => $job->id,
        'block_id' => $blockId,
        'section_kind' => 'site',
        'value' => ['media_id' => $media->id],
    ]);

    return [$job, $media, $task, $version];
}
