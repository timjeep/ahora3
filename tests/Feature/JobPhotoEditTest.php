<?php

use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Media;
use App\Models\MediaVersion;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Support\FormDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * @return array{0: User, 1: FieldJob, 2: string}
 */
function photoEditJob(): array
{
    [$manager, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do',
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
        'name' => 'Edit form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize($definition),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Edit climb',
        'section_kinds' => ['site'],
    ]);
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'SITE-EDIT',
        'name' => 'Edit tower',
    ]);
    $job = $contractor->fieldJobs()->create([
        'name' => 'Edit visit',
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

    return [$manager, $job, $photoId];
}

function photoEditPng(): string
{
    return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
}

/**
 * @return array{0: User, 1: FieldJob, 2: Media}
 */
function uploadedPhotoEdit(): array
{
    Storage::fake('s3');
    [$user, $job, $photoId] = photoEditJob();
    test()->actingAs($user);

    $upload = test()->postJson(route('job.photo-upload', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'original_name' => 'tower.jpg',
    ])->assertOk();

    $media = Media::query()->find($upload->json('media_id'));
    Storage::disk('s3')->put($media->path, photoEditPng());

    test()->putJson(route('job.answer', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'value' => ['media_ids' => [$media->id]],
    ])->assertOk();

    return [$user, $job, $media->fresh()];
}

test('the fill page includes photo versions and an editor url', function () {
    [, $job, $media] = uploadedPhotoEdit();

    $this->get(route('job.fill', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Fill')
            ->where('photos.'.$media->id.'.current_version', 1)
            ->where('photos.'.$media->id.'.versions.0.version', 1)
            ->where('photos.'.$media->id.'.edit_url', fn ($url) => is_string($url) && str_contains($url, '/photo/'.$media->id)));
});

test('saving a photo edit stores a new version and keeps the original', function () {
    [, $job, $media] = uploadedPhotoEdit();

    $started = $this->postJson(route('job.photo-version.start', $job), [
        'media_id' => $media->id,
    ])->assertOk();

    expect($started->json('version'))->toBe(2)
        ->and($media->fresh()->current_version)->toBe(1);

    $path = Media::originalPath($media->id, 2);
    Storage::disk('s3')->put($path, photoEditPng());

    $this->putJson(route('job.photo-version.save', $job), [
        'media_id' => $media->id,
        'version' => 2,
        'edit' => [
            'arrows' => [[
                'color' => '#ef4444',
                'x1' => 1,
                'y1' => 1,
                'x2' => 8,
                'y2' => 8,
            ]],
        ],
    ])->assertOk()
        ->assertJsonPath('photo.current_version', 2)
        ->assertJsonPath('photo.versions.1.version', 2);

    $media->refresh();
    $version = $media->versions()->where('version', 2)->first();

    expect($media->current_version)->toBe(2)
        ->and($media->path)->toBe($path)
        ->and($version)->toBeInstanceOf(MediaVersion::class)
        ->and($version->edit['arrows'][0]['color'] ?? null)->toBe('#ef4444');

    Storage::disk('s3')->assertExists(Media::originalPath($media->id, 1));
    Storage::disk('s3')->assertExists($path);

    $this->get(route('job.fill', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('photos.'.$media->id.'.current_version', 2)
            ->has('photos.'.$media->id.'.versions', 2));
});

test('a photo can be reverted to a previous version', function () {
    [, $job, $media] = uploadedPhotoEdit();

    $this->postJson(route('job.photo-version.start', $job), [
        'media_id' => $media->id,
    ])->assertOk();
    Storage::disk('s3')->put(Media::originalPath($media->id, 2), photoEditPng());
    $this->putJson(route('job.photo-version.save', $job), [
        'media_id' => $media->id,
        'version' => 2,
        'edit' => ['arrows' => []],
    ])->assertOk();

    $this->putJson(route('job.photo-revert', $job), [
        'media_id' => $media->id,
        'version' => 1,
    ])->assertOk()
        ->assertJsonPath('photo.current_version', 1);

    expect($media->fresh()->current_version)->toBe(1)
        ->and($media->fresh()->path)->toBe(Media::originalPath($media->id, 1));

    $this->get(route('job.fill', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('photos.'.$media->id.'.current_version', 1)
            ->has('photos.'.$media->id.'.versions', 2));
});

test('saving a photo version fails until the edited file is uploaded', function () {
    [, $job, $media] = uploadedPhotoEdit();

    $this->postJson(route('job.photo-version.start', $job), [
        'media_id' => $media->id,
    ])->assertOk();

    $this->putJson(route('job.photo-version.save', $job), [
        'media_id' => $media->id,
        'version' => 2,
    ])->assertUnprocessable();

    expect($media->fresh()->current_version)->toBe(1);
});
