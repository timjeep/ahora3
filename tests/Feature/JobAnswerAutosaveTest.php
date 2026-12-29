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
 * @return array{0: User, 1: FieldJob, 2: string, 3: string}
 */
function autosaveJob(): array
{
    [$manager, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do',
    ]);

    $textId = (string) Str::uuid();
    $photoId = (string) Str::uuid();
    $definition = FormDefinition::blank();
    $definition['sections'][0]['pages'][0]['blocks'][] = [
        'id' => $textId,
        'type' => 'text',
        'label' => 'Site name',
        'config' => [],
        'reportStyle' => ['textSize' => 'base', 'width' => 'full', 'tone' => 'default'],
    ];
    $definition['sections'][0]['pages'][0]['blocks'][] = [
        'id' => $photoId,
        'type' => 'photos',
        'label' => 'Tower photos',
        'config' => ['min' => 0, 'max' => 3],
        'reportStyle' => ['textSize' => 'base', 'width' => 'full', 'tone' => 'default'],
    ];

    $form = $contractor->forms()->create([
        'name' => 'Autosave form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize($definition),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Autosave climb',
        'section_kinds' => ['site'],
    ]);
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'SITE-SAVE',
        'name' => 'Autosave tower',
    ]);
    $job = $contractor->fieldJobs()->create([
        'name' => 'Autosave visit',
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

    return [$manager, $job, $textId, $photoId];
}

test('each answer entry is saved on its own and starts the job', function () {
    [$user, $job, $textId] = autosaveJob();
    $this->actingAs($user);

    $this->putJson(route('job.answer', $job), [
        'block_id' => $textId,
        'section_kind' => 'site',
        'equipment_type' => null,
        'equipment_id' => null,
        'value' => ['text' => 'North tower'],
    ])->assertOk()
        ->assertJsonPath('value.text', 'North tower');

    $this->putJson(route('job.answer', $job), [
        'block_id' => $textId,
        'section_kind' => 'site',
        'value' => ['text' => 'South tower'],
    ])->assertOk()
        ->assertJsonPath('value.text', 'South tower');

    expect(Answer::query()->count())->toBe(1)
        ->and(Answer::query()->first()?->value)->toBe(['text' => 'South tower'])
        ->and($job->fresh()->status)->toBe(FieldJob::STATUS_IN_PROGRESS)
        ->and($job->fresh()->started_at)->not->toBeNull();
});

test('photo uploads use a presigned url and the media uuid path', function () {
    Storage::fake('s3');
    [$user, $job, $textId, $photoId] = autosaveJob();
    $this->actingAs($user);

    $first = $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'original_name' => 'tower.jpg',
    ])->assertOk();

    $answer = Answer::query()->where('block_id', $photoId)->first();
    $media = Media::query()->first();

    expect($answer)->not->toBeNull()
        ->and($media)->not->toBeNull()
        ->and($media->disk)->toBe('s3')
        ->and($media->answer_id)->toBe($answer->id)
        ->and($media->path)->toBe($media->id.'/v1/original.png')
        ->and($media->mime)->toBe('image/png')
        ->and($media->versions)->toHaveCount(1)
        ->and($media->versions->first()?->path)->toBe($media->id.'/v1/original.png')
        ->and($first->json('path'))->toBe($media->id.'/v1/original.png')
        ->and($first->json('answer_id'))->toBe($answer->id)
        ->and($first->json('media_id'))->toBe($media->id)
        ->and($first->json('url'))->toBeString()->not->toBeEmpty()
        ->and($first->json('replace'))->toBeFalse();

    $this->putJson(route('job.answer', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'value' => ['media_ids' => [$media->id]],
    ])->assertOk();

    $second = $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'original_name' => 'site.jpg',
    ])->assertOk();

    $secondMedia = Media::query()->whereKey($second->json('media_id'))->first();

    expect($second->json('path'))->toBe($secondMedia?->id.'/v1/original.png')
        ->and($secondMedia?->path)->toBe($secondMedia?->id.'/v1/original.png')
        ->and($second->json('replace'))->toBeFalse()
        ->and($job->fresh()->status)->toBe(FieldJob::STATUS_IN_PROGRESS);

    $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $textId,
        'section_kind' => 'site',
    ])->assertUnprocessable();
});

test('a single photo field keeps the previous upload when replaced', function () {
    Storage::fake('s3');
    [$user, $job, , $photoId] = autosaveJob();
    $definition = $job->formVersion->definition;
    $definition['sections'][0]['pages'][0]['blocks'][1]['config'] = ['min' => 0, 'max' => 1];
    $job->formVersion->update(['definition' => $definition]);
    $this->actingAs($user);

    $first = $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'original_name' => 'first.jpg',
    ])->assertOk();

    $this->putJson(route('job.answer', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'value' => ['media_ids' => [$first->json('media_id')]],
    ])->assertOk();

    $second = $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'original_name' => 'second.jpg',
    ])->assertOk();

    $this->putJson(route('job.answer', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'value' => ['media_ids' => [$second->json('media_id')]],
    ])->assertOk();

    $previous = Media::withTrashed()->find($first->json('media_id'));

    expect($second->json('replace'))->toBeTrue()
        ->and($second->json('media_id'))->not->toBe($first->json('media_id'))
        ->and($second->json('path'))->toBe($second->json('media_id').'/v1/original.png')
        ->and(Media::query()->count())->toBe(1)
        ->and(Media::withTrashed()->count())->toBe(2)
        ->and($previous?->trashed())->toBeTrue()
        ->and($previous?->answer_id)->toBe($first->json('answer_id'));
});

test('removing a photo from an answer keeps the media so it can be restored', function () {
    Storage::fake('s3');
    [$user, $job, , $photoId] = autosaveJob();
    $this->actingAs($user);

    $upload = $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'original_name' => 'tower.jpg',
    ])->assertOk();

    $this->putJson(route('job.answer', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'value' => ['media_ids' => [$upload->json('media_id')]],
    ])->assertOk();

    $this->putJson(route('job.answer', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'value' => ['media_ids' => []],
    ])->assertOk();

    $media = Media::withTrashed()->find($upload->json('media_id'));
    expect($media?->trashed())->toBeTrue()
        ->and($media?->answer_id)->toBe($upload->json('answer_id'));

    $this->putJson(route('job.answer', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
        'value' => ['media_ids' => [$upload->json('media_id')]],
    ])->assertOk();

    expect(Media::query()->find($upload->json('media_id')))->not->toBeNull();
});

test('crew without fill access cannot autosave or request a photo upload', function () {
    [$user, $job, $textId, $photoId] = autosaveJob();
    $viewerRole = Role::query()->create([
        'name' => 'Contractor viewer',
        'slug' => 'contractor-viewer',
        'permissions' => ['contractor.job.view'],
    ]);
    $viewer = User::factory()->create([
        'current_roleable_type' => $user->current_roleable_type,
        'current_roleable_id' => $user->current_roleable_id,
    ]);
    $viewer->roleAssignments()->create([
        'role_id' => $viewerRole->id,
        'roleable_type' => $user->current_roleable_type,
        'roleable_id' => $user->current_roleable_id,
    ]);

    $this->actingAs($viewer);
    $this->putJson(route('job.answer', $job), [
        'block_id' => $textId,
        'section_kind' => 'site',
        'value' => ['text' => 'Nope'],
    ])->assertForbidden();
    $this->postJson(route('job.photo-upload', $job), [
        'block_id' => $photoId,
        'section_kind' => 'site',
    ])->assertForbidden();
});
