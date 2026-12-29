<?php

use App\Models\Antenna;
use App\Models\ClientSite;
use App\Models\Port;
use App\Models\Radio;
use App\Models\Role;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('an antenna lists and stores its ports and radios', function () {
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['site.view', 'site.edit']);
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'TWR-9',
        'name' => 'Tower nine',
    ]);
    $site->clients()->attach($client->id, ['owner' => ClientSite::OWNER_MAIN]);
    $antenna = Antenna::query()->create([
        'site_id' => $site->id,
        'client_id' => $client->id,
        'identifier' => 'ANT-9',
        'sector' => 'A',
        'height' => 30,
        'azimuth' => 10,
        'mdt' => 0,
        'status' => Antenna::STATUS_ACTIVE,
    ]);

    $this->actingAs($user);

    $this->post(route('port.create', [$site, $antenna]), [
        'identifier' => 'P1',
        'technology' => 'B5_850',
        'generation' => '4g',
        'edt' => 2,
        'status' => Port::STATUS_ACTIVE,
    ])->assertRedirect();

    $port = Port::query()->first();
    expect($port->antenna_id)->toBe($antenna->id)
        ->and($port->technology)->toBe('B5_850');

    $this->get(route('port.view', [$site, $antenna, $port]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('port/View')->where('port.identifier', 'P1'));

    $this->put(route('port.update', [$site, $antenna, $port]), [
        'identifier' => 'P1',
        'technology' => 'B2_1900',
        'generation' => '4g',
        'edt' => 3,
        'status' => Port::STATUS_ACTIVE,
    ])->assertRedirect(route('port.view', [$site, $antenna, $port]));

    $this->post(route('radio.create', [$site, $antenna]), [
        'technology' => 'B13_700',
        'generation' => '4g',
        'status' => Radio::STATUS_ACTIVE,
    ])->assertRedirect();

    $radio = Radio::query()->first();
    expect($radio->antenna_id)->toBe($antenna->id);

    $this->getJson(route('port.data', [$site, $antenna]))
        ->assertOk()
        ->assertJsonPath('data.0.identifier', 'P1')
        ->assertJsonPath('data.0.technology', 'B2_1900');

    $this->getJson(route('radio.data', [$site, $antenna]))
        ->assertOk()
        ->assertJsonPath('data.0.technology', 'B13_700');

    $this->delete(route('port.delete', [$site, $antenna, $port]))
        ->assertRedirect(route('antenna.view', [$site, $antenna]));
    $this->delete(route('radio.delete', [$site, $antenna, $radio]))
        ->assertRedirect(route('antenna.view', [$site, $antenna]));

    expect(Port::query()->count())->toBe(0)
        ->and(Radio::query()->count())->toBe(0);
});
