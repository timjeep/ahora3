<?php

use App\Models\Media;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('media file existence checks treat a missing cover as absent', function () {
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
    $media->versions()->create([
        'version' => 1,
        'path' => $path,
        'status' => 'ready',
    ]);
    Storage::disk('local')->put($path, 'png-bytes');

    expect($media->fresh()->fileExists($path))->toBeTrue()
        ->and($media->fileExists($media->id.'/v1/cover.jpg'))->toBeFalse()
        ->and($media->details()['scales'][4]['label'])->toBe('Cover')
        ->and($media->details()['scales'][4]['exists'])->toBeFalse();
});
