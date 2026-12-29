<?php

use App\Models\Currency;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('super admins can view currencies', function () {
    $admin = User::factory()->create(['super_role' => User::SUPERADMIN]);
    Currency::query()->create([
        'name' => 'USD',
        'symbol' => '$',
    ]);

    Currency::query()->create([
        'name' => 'EUR',
        'symbol' => '€',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.currency.list'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/currency/List'));

    $this->getJson(route('admin.currency.data', [
        'name' => 'US',
        'sortBy' => 'name',
        'sortOrder' => 'asc',
        'perPage' => 20,
        'per_page' => 20,
    ]))
        ->assertOk()
        ->assertJsonPath('data.0.name', 'USD')
        ->assertJsonPath('data.0.symbol', '$')
        ->assertJsonPath('pagination.filtered', 1)
        ->assertJsonPath('pagination.total', 2);

    $this->getJson(route('admin.currency.data', [
        'sortBy' => 'name',
        'sortOrder' => 'desc',
        'perPage' => 20,
        'per_page' => 20,
    ]))
        ->assertOk()
        ->assertJsonPath('data.0.name', 'USD')
        ->assertJsonPath('data.1.name', 'EUR');
});

test('non admins cannot view currencies', function () {
    [$user] = makeOrganizationUser();

    $this->actingAs($user)
        ->get(route('admin.currency.list'))
        ->assertUnauthorized();

    $this->actingAs($user)
        ->getJson(route('admin.currency.data'))
        ->assertUnauthorized();
});

test('super admins can create update and delete currencies', function () {
    $admin = User::factory()->create(['super_role' => User::SUPERADMIN]);
    $this->actingAs($admin);

    $this->get(route('admin.currency.new'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/currency/Edit')
            ->where('currency', null));

    $this->post(route('admin.currency.create'), [
        'name' => '  CAD  ',
        'symbol' => '  $  ',
    ])->assertRedirect();

    $currency = Currency::query()->where('name', 'CAD')->first();

    expect($currency)->not->toBeNull()
        ->and($currency->symbol)->toBe('$');

    $this->get(route('admin.currency.edit', $currency))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/currency/Edit')
            ->where('currency.name', 'CAD')
            ->where('currency.symbol', '$'));

    $this->put(route('admin.currency.update', $currency), [
        'name' => 'CAD',
        'symbol' => 'C$',
    ])->assertRedirect(route('admin.currency.edit', $currency));

    expect($currency->refresh()->symbol)->toBe('C$');

    $this->delete(route('admin.currency.delete', $currency))
        ->assertRedirect(route('admin.currency.list'));

    expect(Currency::query()->whereKey($currency->id)->exists())->toBeFalse();
});

test('currency names must be unique and both fields are required', function () {
    $admin = User::factory()->create(['super_role' => User::SUPERADMIN]);
    Currency::query()->create([
        'name' => 'USD',
        'symbol' => '$',
    ]);
    $this->actingAs($admin);

    $this->post(route('admin.currency.create'), [
        'name' => '',
        'symbol' => '',
    ])->assertSessionHasErrors(['name', 'symbol']);

    $this->post(route('admin.currency.create'), [
        'name' => 'USD',
        'symbol' => '$',
    ])->assertSessionHasErrors('name');
});

test('non admins cannot change currencies', function () {
    [$user] = makeOrganizationUser();
    $currency = Currency::query()->create([
        'name' => 'EUR',
        'symbol' => '€',
    ]);

    $this->actingAs($user)
        ->get(route('admin.currency.new'))
        ->assertUnauthorized();

    $this->actingAs($user)
        ->post(route('admin.currency.create'), [
            'name' => 'CAD',
            'symbol' => '$',
        ])
        ->assertUnauthorized();

    $this->actingAs($user)
        ->put(route('admin.currency.update', $currency), [
            'name' => 'EUR',
            'symbol' => 'E',
        ])
        ->assertUnauthorized();

    $this->actingAs($user)
        ->delete(route('admin.currency.delete', $currency))
        ->assertUnauthorized();

    expect($currency->refresh()->symbol)->toBe('€');
});
