<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a user can save metric or sae units', function (string $units) {
    $user = User::factory()->create(['units' => $units === 'metric' ? 'sae' : 'metric']);

    $this->actingAs($user)
        ->patch(route('preferences.units'), ['units' => $units])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('preferences.edit'));

    expect($user->fresh()->units)->toBe($units);
})->with(['metric', 'sae']);

test('an unsupported unit is rejected', function () {
    $user = User::factory()->create(['units' => 'metric']);

    $this->actingAs($user)
        ->from(route('preferences.edit'))
        ->patch(route('preferences.units'), ['units' => 'imperial'])
        ->assertRedirect(route('preferences.edit'))
        ->assertSessionHasErrors('units');

    expect($user->fresh()->units)->toBe('metric');
});

test('a guest cannot change units', function () {
    $this->patch(route('preferences.units'), ['units' => 'sae'])
        ->assertRedirect(route('login'));
});

test('a user can save all or required cookies', function (string $cookies) {
    $user = User::factory()->create(['cookies' => $cookies === 'all' ? 'required' : 'all']);

    $this->actingAs($user)
        ->from(route('preferences.edit'))
        ->patch(route('preferences.cookies'), ['cookies' => $cookies])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('preferences.edit'));

    expect($user->fresh()->cookies)->toBe($cookies);

    $this->actingAs($user)
        ->get(route('preferences.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('auth.user.cookies', $cookies));
})->with(['all', 'required']);

test('an unsupported cookie choice is rejected', function () {
    $user = User::factory()->create(['cookies' => 'required']);

    $this->actingAs($user)
        ->from(route('preferences.edit'))
        ->patch(route('preferences.cookies'), ['cookies' => 'marketing'])
        ->assertRedirect(route('preferences.edit'))
        ->assertSessionHasErrors('cookies');

    expect($user->fresh()->cookies)->toBe('required');
});

test('a guest cannot change cookie choices', function () {
    $this->patch(route('preferences.cookies'), ['cookies' => 'all'])
        ->assertRedirect(route('login'));
});
