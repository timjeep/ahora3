<?php

use App\Models\Currency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function organizationFields(array $extra = []): array
{
    return [
        'name' => 'Acme',
        ...$extra,
    ];
}

test('a contractor organization page shows the brand and saves a logo and icon', function () {
    Storage::fake(config('media.brand_disk'));
    [$user, $contractor] = makeOrganizationUser('contractor', ['contractor.edit']);
    $this->actingAs($user);

    $this->get(route('contractor.show'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('contractor/View')
            ->where('organization.name', 'Acme')
            ->where('canEdit', true)
            ->where('logoUrl', null)
            ->where('iconUrl', null));

    $this->put(route('contractor.update'), organizationFields([
        'logo' => UploadedFile::fake()->image('logo.png', 800, 200),
        'icon' => UploadedFile::fake()->image('icon.png', 512, 512),
    ]))->assertRedirect(route('contractor.show'));

    $contractor->refresh();
    $logoKey = 'branding/contractors/'.$contractor->id.'/logo.png';
    $iconKey = 'branding/contractors/'.$contractor->id.'/icon.png';
    expect($contractor->logo)->toBe($logoKey)
        ->and($contractor->favicon)->toBe($iconKey);
    Storage::disk(config('media.brand_disk'))->assertExists($logoKey);
    Storage::disk(config('media.brand_disk'))->assertExists($iconKey);

    $this->get(route('contractor.show'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('logoUrl', fn ($url) => is_string($url) && str_contains($url, $logoKey))
            ->where('iconUrl', fn ($url) => is_string($url) && str_contains($url, $iconKey)));

    $this->put(route('contractor.update'), organizationFields([
        'remove_logo' => true,
    ]))->assertRedirect(route('contractor.show'));

    $contractor->refresh();
    expect($contractor->logo)->toBeNull()
        ->and($contractor->favicon)->toBe($iconKey);
});

test('a contractor without edit permission can view the organization but not change it', function () {
    [$user] = makeOrganizationUser();
    $this->actingAs($user);

    $this->get(route('contractor.show'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('contractor/View')
            ->where('canEdit', false));

    $this->get(route('contractor.edit'))->assertUnauthorized();
    $this->put(route('contractor.update'), organizationFields())->assertUnauthorized();
});

test('a client organization page stores its own logo and icon', function () {
    Storage::fake(config('media.brand_disk'));
    [$user, , $client] = makeOrganizationUser('client', ['client.edit']);
    $this->actingAs($user);

    $this->get(route('client.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('client/Edit'));

    $this->put(route('client.update'), organizationFields([
        'name' => 'North Client',
        'logo' => UploadedFile::fake()->image('wordmark.png', 800, 200),
        'icon' => UploadedFile::fake()->image('mark.jpg', 512, 512),
    ]))->assertRedirect(route('client.show'));

    $client->refresh();
    expect($client->logo)->toBe('branding/clients/'.$client->id.'/logo.png')
        ->and($client->favicon)->toBe('branding/clients/'.$client->id.'/icon.jpg');
    Storage::disk(config('media.brand_disk'))->assertExists($client->logo);
    Storage::disk(config('media.brand_disk'))->assertExists($client->favicon);
});

test('a local branding file is served when the disk has no public url', function () {
    $disk = config('media.brand_disk');
    Storage::fake($disk);
    config(["filesystems.disks.{$disk}.url" => null]);
    [$user, $contractor] = makeOrganizationUser('contractor', ['contractor.edit']);
    $this->actingAs($user);

    $this->put(route('contractor.update'), organizationFields([
        'icon' => UploadedFile::fake()->image('icon.png', 512, 512),
    ]))->assertRedirect(route('contractor.show'));

    $contractor->refresh();
    $this->get(route('branding.show', [
        'owner' => 'contractors',
        'id' => $contractor->id,
        'file' => 'icon.png',
    ]))->assertOk();

    $this->get(route('branding.show', [
        'owner' => 'contractors',
        'id' => $contractor->id,
        'file' => 'logo.png',
    ]))->assertNotFound();
});

test('email telephone and currency save and show on both organization pages', function () {
    $currency = Currency::query()->create(['name' => 'CAD', 'symbol' => '$']);
    [$contractorUser, $contractor] = makeOrganizationUser('contractor', ['contractor.edit']);
    [$clientUser, , $client] = makeOrganizationUser('client', ['client.edit']);

    $this->actingAs($contractorUser)
        ->put(route('contractor.update'), [
            'name' => 'Acme',
            'email' => 'ada@example.com',
            'telephone' => '555-0100',
            'currency_id' => $currency->id,
            'background_color' => '#112233',
        ])->assertRedirect(route('contractor.show'));

    $contractor->refresh();
    expect($contractor->email)->toBe('ada@example.com')
        ->and($contractor->telephone)->toBe('555-0100')
        ->and($contractor->currency_id)->toBe($currency->id)
        ->and($contractor->background_color)->toBe('#112233');

    $this->get(route('contractor.show'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('organization.email', 'ada@example.com')
            ->where('organization.telephone', '555-0100')
            ->where('organization.currency', 'CAD $')
            ->where('organization.background_color', '#112233'));

    $this->get(route('contractor.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('contractor.email', 'ada@example.com')
            ->where('contractor.telephone', '555-0100')
            ->where('contractor.currency_id', $currency->id)
            ->where('contractor.background_color', '#112233')
            ->where('currencies.0.name', 'CAD $'));

    $this->actingAs($clientUser)
        ->put(route('client.update'), [
            'name' => 'North Client',
            'email' => '',
            'telephone' => '',
            'currency_id' => '',
        ])->assertRedirect(route('client.show'));

    $client->refresh();
    expect($client->email)->toBeNull()
        ->and($client->telephone)->toBeNull()
        ->and($client->currency_id)->toBeNull();
});

test('an absolute brand url is left unchanged', function () {
    [$user, $contractor] = makeOrganizationUser('contractor', ['contractor.edit']);
    $contractor->forceFill([
        'logo' => 'https://cdn.example/logo.png',
        'favicon' => 'https://cdn.example/favicon.ico',
    ])->save();
    $this->actingAs($user);

    $this->get(route('contractor.show'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('logoUrl', 'https://cdn.example/logo.png')
            ->where('iconUrl', 'https://cdn.example/favicon.ico'));
});
