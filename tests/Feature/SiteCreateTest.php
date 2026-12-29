<?php

use App\Models\Client;
use App\Models\ClientSite;
use App\Models\Country;
use App\Models\Role;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a contractor can open the new site page and create a site', function () {
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['site.view', 'site.edit']);
    $colocate = Client::query()->create(['name' => 'Colocate']);
    $contractor->clients()->attach($colocate->id);

    $this->actingAs($user);

    $this->get(route('site.new'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('site/Edit')->where('site', null));

    $this->post(route('site.create'), [
        'identifier' => 'TWR-1',
        'name' => 'North tower',
        'owner_id' => ['id' => $client->id],
        'colocate_ids' => [['id' => $colocate->id]],
        'island' => 'Anguilla',
    ])->assertRedirect();

    $site = Site::query()->where('identifier', 'TWR-1')->first();
    expect($site)->not->toBeNull()
        ->and($site->contractor_id)->toBe($contractor->id)
        ->and($site->name)->toBe('North tower')
        ->and($site->island)->toBe('Anguilla');

    expect($site->clients()->where('clients.id', $client->id)->first()?->pivot->owner)->toBe(ClientSite::OWNER_MAIN)
        ->and($site->clients()->where('clients.id', $colocate->id)->first()?->pivot->owner)->toBe(ClientSite::OWNER_SECONDARY);

    $this->delete(route('site.delete', $site))->assertRedirect(route('site.list'));
    expect(Site::query()->find($site->id))->toBeNull();
});

test('a client cannot create a site', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CLIENT, ['site.view', 'site.edit']);

    $this->actingAs($user);

    $this->get(route('site.new'))->assertForbidden();
    $this->post(route('site.create'), [
        'identifier' => 'TWR-2',
        'name' => 'Client tower',
        'owner_id' => $user->current_roleable_id,
    ])->assertForbidden();
});

test('creating a site requires site edit permission', function () {
    [$user, , $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['site.view']);

    $this->actingAs($user);

    $this->get(route('site.new'))->assertUnauthorized();
    $this->post(route('site.create'), [
        'identifier' => 'TWR-3',
        'name' => 'Locked tower',
        'owner_id' => $client->id,
    ])->assertForbidden();
});

test('site list filters by name or identifier, client, country, and island', function () {
    [$user, $contractor, $owner] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['site.view']);
    $colocate = Client::query()->create(['name' => 'Colocate']);
    $contractor->clients()->attach($colocate->id);
    Country::query()->create(['code' => 'AI', 'name' => 'Anguilla']);

    $north = $contractor->sites()->create([
        'identifier' => 'N-1',
        'name' => 'North tower',
        'island' => 'Anguilla',
        'country_code' => 'AI',
    ]);
    $south = $contractor->sites()->create([
        'identifier' => 'S-2',
        'name' => 'South tower',
        'island' => 'Barbuda',
    ]);
    $north->clients()->attach($owner->id, ['owner' => ClientSite::OWNER_MAIN]);
    $south->clients()->attach($colocate->id, ['owner' => ClientSite::OWNER_MAIN]);
    $south->clients()->attach($owner->id, ['owner' => ClientSite::OWNER_SECONDARY]);

    $this->actingAs($user);

    $this->getJson(route('site.data', ['name' => 'S-2']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.identifier', 'S-2');

    $this->getJson(route('site.data', ['name' => 'S-2', 'map' => 1]))
        ->assertOk()
        ->assertJsonPath('data.0.identifier', 'S-2')
        ->assertJsonPath('data.0.latitude', null);

    $this->getJson(route('site.data', ['name' => 'North']))
        ->assertOk()
        ->assertJsonPath('data.0.identifier', 'N-1');

    $this->getJson(route('site.data', ['client_id' => $owner->id]))
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $this->getJson(route('site.data', ['client_id' => $colocate->id]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.identifier', 'S-2');

    $this->getJson(route('site.data', ['country_code' => 'AI']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.identifier', 'N-1');

    $this->getJson(route('site.data', ['island' => 'bar']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.identifier', 'S-2');
});
