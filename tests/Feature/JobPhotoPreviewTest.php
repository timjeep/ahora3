<?php

use App\Models\Answer;
use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Media;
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
function photoPreviewJob(int $max = 3): array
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
        'config' => ['min' => 0, 'max' => $max],
        'reportStyle' => ['textSize' => 'base', 'width' => 'full', 'tone' => 'default'],
    ];

    $form = $contractor->forms()->create([
        'name' => 'Preview form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize($definition),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Preview climb',
        'section_kinds' => ['site'],
    ]);
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'SITE-PREVIEW',
        'name' => 'Preview tower',
    ]);
    $job = $contractor->fieldJobs()->create([
        'name' => 'Preview visit',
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

function photoPreviewPng(): string
{
    return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
}

test('photo upload returns a preview url and the fill page includes uploaded photos', function () {
    Storage::fake('s3');
    [$user, $job, $photoId] = photoPreviewJob();
    $this->actingAs($user);

    $upload = $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'original_name' => 'tower.jpg',
    ])->assertOk();

    expect($upload->json('preview_url'))->toBeString()->not->toBeEmpty();

    $media = Media::query()->find($upload->json('media_id'));
    Storage::disk('s3')->put($media->path, photoPreviewPng());

    $this->putJson(route('job.answer', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'value' => ['media_ids' => [$media->id]],
    ])->assertOk();

    $this->get(route('job.fill', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Fill')
            ->has('photos.'.$media->id)
            ->where('photos.'.$media->id.'.id', $media->id)
            ->where('photos.'.$media->id.'.name', 'tower.jpg')
            ->where('photos.'.$media->id.'.url', fn ($url) => is_string($url) && $url !== ''));
});

test('the fill page uses the thumbnail when the scaler has written one', function () {
    Storage::fake('s3');
    [$user, $job, $photoId] = photoPreviewJob();
    $this->actingAs($user);

    $upload = $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'original_name' => 'tower.jpg',
    ])->assertOk();

    $media = Media::query()->with('versions')->find($upload->json('media_id'));
    Storage::disk('s3')->put($media->path, photoPreviewPng());
    $this->artisan('media:scale')->assertSuccessful();

    $this->putJson(route('job.answer', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'value' => ['media_ids' => [$media->id]],
    ])->assertOk();

    $thumb = $media->fresh()->versions->first()?->thumb_path;
    expect($thumb)->toBe($media->id.'/v1/thumb.jpg');
    Storage::disk('s3')->assertExists($thumb);

    $this->get(route('job.fill', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('photos.'.$media->id.'.url', fn ($url) => is_string($url) && str_contains($url, 'thumb.jpg')));
});

test('removing a previewed photo drops it from the fill payload and keeps the media', function () {
    Storage::fake('s3');
    [$user, $job, $photoId] = photoPreviewJob();
    $this->actingAs($user);

    $upload = $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'original_name' => 'tower.jpg',
    ])->assertOk();

    $media = Media::query()->find($upload->json('media_id'));
    Storage::disk('s3')->put($media->path, photoPreviewPng());

    $this->putJson(route('job.answer', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'value' => ['media_ids' => [$media->id]],
    ])->assertOk();

    $this->putJson(route('job.answer', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'value' => ['media_ids' => []],
    ])->assertOk();

    $this->get(route('job.fill', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Fill')
            ->where('answers.0.value.media_ids', [])
            ->where('deletedPhotos.'.$photoId.'||', [$media->id])
            ->where('photos.'.$media->id.'.name', 'tower.jpg'));

    expect(Media::withTrashed()->find($media->id)?->trashed())->toBeTrue()
        ->and(Answer::query()->where('block_id', $photoId)->first()?->value)->toBe(['media_ids' => []]);
});

test('a removed photo can be added back while the field has room', function () {
    Storage::fake('s3');
    [$user, $job, $photoId] = photoPreviewJob(2);
    $this->actingAs($user);

    $kept = $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'original_name' => 'kept.jpg',
    ])->assertOk();
    $removed = $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'original_name' => 'removed.jpg',
    ])->assertOk();

    foreach ([$kept, $removed] as $upload) {
        $media = Media::query()->find($upload->json('media_id'));
        Storage::disk('s3')->put($media->path, photoPreviewPng());
    }

    $this->putJson(route('job.answer', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'value' => ['media_ids' => [$kept->json('media_id'), $removed->json('media_id')]],
    ])->assertOk();

    $this->putJson(route('job.answer', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'value' => ['media_ids' => [$kept->json('media_id')]],
    ])->assertOk();

    $this->get(route('job.fill', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('deletedPhotos.'.$photoId.'||', [$removed->json('media_id')])
            ->has('photos.'.$removed->json('media_id')));

    $this->putJson(route('job.answer', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'value' => ['media_ids' => [$kept->json('media_id'), $removed->json('media_id')]],
    ])->assertOk();

    expect(Media::query()->find($removed->json('media_id')))->not->toBeNull();

    $this->get(route('job.fill', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('deletedPhotos', [])
            ->where('answers.0.value.media_ids', [$kept->json('media_id'), $removed->json('media_id')]));
});

test('a photo field rejects another upload once the maximum is reached', function () {
    Storage::fake('s3');
    [$user, $job, $photoId] = photoPreviewJob(2);
    $this->actingAs($user);

    $ids = [];
    foreach (['first.jpg', 'second.jpg'] as $name) {
        $upload = $this->postJson(route('job.photo-upload', $job), [
            'block_id' => $photoId,
            'section_kind' => 'site',
            'original_name' => $name,
        ])->assertOk();
        $ids[] = $upload->json('media_id');
        $this->putJson(route('job.answer', $job), [
            'block_id' => $photoId,
            'section_kind' => 'site',
            'value' => ['media_ids' => $ids],
        ])->assertOk();
    }

    $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'original_name' => 'third.jpg',
    ])->assertUnprocessable();
});
