<?php

use App\Models\Media;
use App\Models\MediaVersion;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('the scaler writes thumbnail, report, and full copies from the original', function () {
    Storage::fake('local');
    [, $contractor] = makeOrganizationUser(Role::LEVEL_CONTRACTOR);
    $media = Media::query()->create([
        'contractor_id' => $contractor->id,
        'disk' => 'local',
        'path' => 'pending',
        'mime' => 'image/png',
        'original_name' => 'tower.png',
        'purpose' => Media::PURPOSE_PHOTO,
        'current_version' => 1,
    ]);
    $path = Media::originalPath($media->id);
    $media->update(['path' => $path]);
    $version = $media->versions()->create([
        'version' => 1,
        'path' => $path,
        'status' => MediaVersion::STATUS_PENDING,
    ]);

    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    Storage::disk('local')->put($path, $png);

    $this->artisan('media:scale')
        ->expectsOutput('Scaled 1 photo.')
        ->assertSuccessful();

    $version->refresh();
    expect($version->status)->toBe(MediaVersion::STATUS_READY)
        ->and($version->thumb_path)->toBe($media->id.'/v1/thumb.jpg')
        ->and($version->report_path)->toBe($media->id.'/v1/report.jpg')
        ->and($version->full_path)->toBe($media->id.'/v1/full.jpg');

    Storage::disk('local')->assertExists($version->thumb_path);
    Storage::disk('local')->assertExists($version->report_path);
    Storage::disk('local')->assertExists($version->full_path);
    Storage::disk('local')->assertExists($path);
});

test('the scaler skips versions whose media was deleted', function () {
    Storage::fake('local');
    [, $contractor] = makeOrganizationUser(Role::LEVEL_CONTRACTOR);
    $media = Media::query()->create([
        'contractor_id' => $contractor->id,
        'disk' => 'local',
        'path' => 'pending',
        'mime' => 'image/png',
        'original_name' => 'removed.png',
        'purpose' => Media::PURPOSE_PHOTO,
        'current_version' => 1,
    ]);
    $path = Media::originalPath($media->id);
    $media->update(['path' => $path]);
    $version = $media->versions()->create([
        'version' => 1,
        'path' => $path,
        'status' => MediaVersion::STATUS_PENDING,
    ]);
    $media->delete();

    $this->artisan('media:scale')
        ->expectsOutput('Scaled 0 photos.')
        ->assertSuccessful();

    $version->refresh();
    expect($version->status)->toBe(MediaVersion::STATUS_PENDING);
});
