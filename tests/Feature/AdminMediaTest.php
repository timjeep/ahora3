<?php

use App\Models\Contractor;
use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('super admins can list media and open its details', function () {
    Storage::fake('local');
    [, $contractor] = makeOrganizationUser();
    $admin = User::factory()->create(['super_role' => User::SUPERADMIN]);

    $photo = Media::query()->create([
        'contractor_id' => $contractor->id,
        'disk' => 'local',
        'path' => $contractor->id.'/photos/tower.jpg',
        'mime' => 'image/png',
        'original_name' => 'tower.jpg',
        'purpose' => Media::PURPOSE_PHOTO,
    ]);
    Media::query()->create([
        'contractor_id' => $contractor->id,
        'disk' => 'local',
        'path' => $contractor->id.'/reports/visit.pdf',
        'mime' => 'application/pdf',
        'original_name' => 'visit.pdf',
        'purpose' => Media::PURPOSE_REPORT,
    ]);
    $other = Contractor::query()->create(['name' => 'Other']);
    Media::query()->create([
        'contractor_id' => $other->id,
        'disk' => 'local',
        'path' => $other->id.'/photos/other.jpg',
        'mime' => 'image/jpeg',
        'original_name' => 'other.jpg',
        'purpose' => Media::PURPOSE_PHOTO,
    ]);

    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    Storage::disk('local')->put($photo->path, $png);
    Storage::disk('local')->put($photo->sizePath(Media::SIZE_REPORT), 'scale-bytes');

    $this->actingAs($admin)
        ->get(route('admin.media.list'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/media/List')
            ->has('contractors', 2)
            ->where('contractors.0.name', 'Acme')
            ->where('contractors.1.name', 'Other'));

    $this->getJson(route('admin.media.data', [
        'name' => 'tower',
        'purpose' => 'photo',
        'contractor' => $contractor->id,
        'sortBy' => 'original_name',
        'sortOrder' => 'asc',
        'perPage' => 20,
        'per_page' => 20,
    ]))
        ->assertOk()
        ->assertJsonPath('data.0.original_name', 'tower.jpg')
        ->assertJsonPath('data.0.contractor', 'Acme')
        ->assertJsonPath('pagination.filtered', 1)
        ->assertJsonPath('pagination.total', 3);

    $box = (object) ['url' => null];
    $this->get(route('admin.media.show', $photo))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/media/Show')
            ->where('media.original_name', 'tower.jpg')
            ->where('media.contractor.name', 'Acme')
            ->where('media.width', 1)
            ->where('media.height', 1)
            ->where('media.scales.0.label', 'Original')
            ->where('media.scales.0.exists', true)
            ->where('media.scales.1.label', 'Thumbnail')
            ->where('media.scales.1.exists', false)
            ->where('media.scales.2.label', 'Report')
            ->where('media.scales.2.exists', true)
            ->where('media.scales.2.url', function (string $url) use ($box): bool {
                $box->url = $url;

                return str_contains($url, '/report');
            }));

    $this->get($box->url)
        ->assertOk()
        ->assertStreamedContent('scale-bytes');
});

test('non admins cannot view media', function () {
    [$user, $contractor] = makeOrganizationUser();
    $media = Media::query()->create([
        'contractor_id' => $contractor->id,
        'disk' => 'local',
        'path' => $contractor->id.'/photos/tower.jpg',
        'mime' => 'image/jpeg',
        'original_name' => 'tower.jpg',
        'purpose' => Media::PURPOSE_PHOTO,
    ]);

    $this->actingAs($user)
        ->get(route('admin.media.list'))
        ->assertUnauthorized();

    $this->actingAs($user)
        ->getJson(route('admin.media.data'))
        ->assertUnauthorized();

    $this->actingAs($user)
        ->get(route('admin.media.show', $media))
        ->assertUnauthorized();
});
