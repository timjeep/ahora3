<?php

use App\Models\Client;
use App\Models\Contractor;
use App\Models\Currency;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.url' => 'http://tower.localhost']);
});

test('admin contractor and client lists filter sort and paginate', function () {
    $admin = User::factory()->create(['super_role' => User::SUPERADMIN]);
    Contractor::query()->create(['name' => 'Alpha Tower', 'domain' => 'alpha.test', 'active' => true]);
    Contractor::query()->create(['name' => 'Beta Works', 'domain' => 'beta.test', 'active' => false]);
    Client::query()->create(['name' => 'Alpha Client', 'email' => 'alpha@example.com']);
    Client::query()->create(['name' => 'Beta Client', 'email' => 'beta@example.com']);
    $this->actingAs($admin);

    $this->get(route('admin.contractor.list'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/contractor/List'));

    $this->getJson(route('admin.contractor.data', [
        'name' => 'Alpha',
        'sortBy' => 'name',
        'sortOrder' => 'asc',
        'perPage' => 1,
        'per_page' => 1,
    ]))
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Alpha Tower')
        ->assertJsonPath('data.0.domain', 'alpha.test')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('pagination.filtered', 1)
        ->assertJsonPath('pagination.per_page', 1);

    $this->getJson(route('admin.contractor.data', [
        'sortBy' => 'name',
        'sortOrder' => 'desc',
        'perPage' => 20,
        'per_page' => 20,
    ]))->assertJsonPath('data.0.name', 'Beta Works');

    $this->get(route('admin.client.list'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/client/List'));

    $this->getJson(route('admin.client.data', [
        'name' => 'Beta',
        'sortBy' => 'email',
        'sortOrder' => 'asc',
        'perPage' => 20,
        'per_page' => 20,
    ]))
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Beta Client')
        ->assertJsonPath('data.0.email', 'beta@example.com')
        ->assertJsonCount(1, 'data');
});

test('admin contractor and client edit pages save the shared form fields', function () {
    $admin = User::factory()->create(['super_role' => User::SUPERADMIN]);
    $contractor = Contractor::query()->create(['name' => 'Summit', 'active' => true, 'units' => 'metric']);
    $client = Client::query()->create(['name' => 'Metro', 'units' => 'metric']);
    $this->actingAs($admin);

    $this->get(route('admin.contractor.edit', $contractor))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/contractor/Edit')
            ->where('contractor.name', 'Summit')
            ->where('units.metric', 'Metric'));

    $this->put(route('admin.contractor.update', $contractor), [
        'name' => 'Summit',
        'active' => false,
        'units' => 'sae',
    ])->assertRedirect(route('admin.contractor.edit', $contractor));

    expect($contractor->fresh()->active)->toBeFalse()
        ->and($contractor->fresh()->units)->toBe('sae');

    $this->get(route('admin.client.edit', $client))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/client/Edit')
            ->where('client.name', 'Metro')
            ->where('units.sae', 'SAE'));

    $this->put(route('admin.client.update', $client), [
        'name' => 'Metro Works',
        'long_name' => 'Metro Works Limited',
        'units' => 'sae',
    ])->assertRedirect(route('admin.client.edit', $client));

    expect($client->fresh()->name)->toBe('Metro Works')
        ->and($client->fresh()->units)->toBe('sae');
});

test('admin organization forms save currency logo icon and color scheme', function () {
    Storage::fake(config('media.brand_disk'));
    $admin = User::factory()->create(['super_role' => User::SUPERADMIN]);
    $currency = Currency::query()->create(['name' => 'CAD', 'symbol' => '$']);
    $contractor = Contractor::query()->create(['name' => 'Summit', 'active' => true]);
    $client = Client::query()->create(['name' => 'Metro']);
    $this->actingAs($admin);

    $this->get(route('admin.contractor.edit', $contractor))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('currencies.0.name', 'CAD $'));

    $this->put(route('admin.contractor.update', $contractor), [
        'name' => 'Summit',
        'active' => true,
        'currency_id' => $currency->id,
        'background_color' => '#112233',
        'logo' => UploadedFile::fake()->image('logo.png', 800, 200),
        'icon' => UploadedFile::fake()->image('icon.png', 512, 512),
    ])->assertRedirect(route('admin.contractor.edit', $contractor));

    $contractor->refresh();
    $logoKey = 'branding/contractors/'.$contractor->id.'/logo.png';
    $iconKey = 'branding/contractors/'.$contractor->id.'/icon.png';
    expect($contractor->currency_id)->toBe($currency->id)
        ->and($contractor->background_color)->toBe('#112233')
        ->and($contractor->logo)->toBe($logoKey)
        ->and($contractor->favicon)->toBe($iconKey);
    Storage::disk(config('media.brand_disk'))->assertExists($logoKey);
    Storage::disk(config('media.brand_disk'))->assertExists($iconKey);

    $this->put(route('admin.contractor.update', $contractor), [
        'name' => 'Summit',
        'active' => true,
        'remove_icon' => true,
    ])->assertRedirect(route('admin.contractor.edit', $contractor));

    $contractor->refresh();
    expect($contractor->logo)->toBe($logoKey)
        ->and($contractor->favicon)->toBeNull();
    Storage::disk(config('media.brand_disk'))->assertMissing($iconKey);

    $this->put(route('admin.contractor.update', $contractor), [
        'name' => 'Summit',
        'active' => true,
        'currency_id' => '',
        'background_color' => '',
        'remove_logo' => true,
    ])->assertRedirect(route('admin.contractor.edit', $contractor));

    $contractor->refresh();
    expect($contractor->currency_id)->toBeNull()
        ->and($contractor->background_color)->toBeNull()
        ->and($contractor->logo)->toBeNull()
        ->and($contractor->favicon)->toBeNull();

    $this->put(route('admin.client.update', $client), [
        'name' => 'Metro',
        'currency_id' => $currency->id,
        'background_color' => '#abc',
        'logo' => UploadedFile::fake()->image('logo.png', 800, 200),
        'icon' => UploadedFile::fake()->image('icon.png', 256, 256),
    ])->assertRedirect(route('admin.client.edit', $client));

    $client->refresh();
    expect($client->currency_id)->toBe($currency->id)
        ->and($client->background_color)->toBe('#abc')
        ->and($client->logo)->toBe('branding/clients/'.$client->id.'/logo.png')
        ->and($client->favicon)->toBe('branding/clients/'.$client->id.'/icon.png');
    Storage::disk(config('media.brand_disk'))->assertExists('branding/clients/'.$client->id.'/logo.png');
    Storage::disk(config('media.brand_disk'))->assertExists('branding/clients/'.$client->id.'/icon.png');
});

test('a custom domain matches the contractor with or without www', function () {
    $contractor = Contractor::query()->create([
        'name' => 'Jo-Na',
        'domain' => 'jonatelco.org',
        'domain2' => 'jona.example',
        'active' => true,
        'background_color' => 'not-a-color',
        'logo' => 'https://cdn.example/logo.png',
    ]);
    Contractor::query()->create([
        'name' => 'Closed',
        'domain' => 'closed.example',
        'active' => false,
    ]);

    expect(Contractor::findByHost('jonatelco.org')?->is($contractor))->toBeTrue()
        ->and(Contractor::findByHost('www.jonatelco.org')?->is($contractor))->toBeTrue()
        ->and(Contractor::findByHost('WWW.Jona.Example')?->is($contractor))->toBeTrue()
        ->and(Contractor::findByHost('closed.example'))->toBeNull()
        ->and(Contractor::findByHost('tower.localhost'))->toBeNull()
        ->and($contractor->brandPayload()['background_color'])->toBeNull()
        ->and($contractor->brandPayload()['logo'])->toBe('https://cdn.example/logo.png');
});

test('an empty session takes the custom domain contractor without saving the user', function () {
    $contractor = Contractor::query()->create([
        'name' => 'Jo-Na',
        'domain' => 'jonatelco.org',
        'active' => true,
        'background_color' => '#112233',
        'logo' => 'https://cdn.example/logo.png',
        'favicon' => 'https://cdn.example/favicon.ico',
    ]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('http://jonatelco.org/login')
        ->assertRedirect();

    expect(session('current_roleable_type'))->toBe(Contractor::class)
        ->and(session('current_roleable_id'))->toBe($contractor->id)
        ->and(session('ui.mode'))->toBe('contractor')
        ->and($user->fresh()->current_roleable_type)->toBeNull()
        ->and($user->fresh()->current_roleable_id)->toBeNull();

    auth()->logout();
    $this->flushSession();

    $this->get('http://jonatelco.org/login')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('brand.name', 'Jo-Na')
            ->where('brand.logo', 'https://cdn.example/logo.png')
            ->where('brand.favicon', 'https://cdn.example/favicon.ico')
            ->where('brand.background_color', '#112233'));
});

test('a custom domain leaves an existing session organization in place', function () {
    $hostContractor = Contractor::query()->create([
        'name' => 'Jo-Na',
        'domain' => 'jonatelco.org',
        'active' => true,
        'background_color' => '#abcdef',
    ]);
    $sessionContractor = Contractor::query()->create([
        'name' => 'Summit',
        'domain' => 'summit.test',
        'active' => true,
    ]);

    $this->withSession([
        'current_roleable_type' => Contractor::class,
        'current_roleable_id' => $sessionContractor->id,
        'ui.mode' => 'admin',
    ])->get('http://jonatelco.org/login')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('brand.name', $hostContractor->name)
            ->where('brand.background_color', '#abcdef'));

    expect(session('current_roleable_id'))->toBe($sessionContractor->id)
        ->and(session('ui.mode'))->toBe('admin');

    $this->flushSession();

    $this->get('http://tower.localhost/login')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('brand', null));

    expect(session('current_roleable_id'))->toBeNull();
});
