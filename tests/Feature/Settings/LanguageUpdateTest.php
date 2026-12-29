<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the preferences page offers english french and spanish', function () {
    $user = User::factory()->create();
    $user->refresh();

    $this->actingAs($user)
        ->get(route('preferences.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/Preferences')
            ->where('locale', 'en')
            ->where('supported_locales', ['en', 'fr', 'es'])
            ->where('locale_names.en', 'English')
            ->where('locale_names.fr', 'Français')
            ->where('locale_names.es', 'Español')
            ->where('auth.user.units', 'metric')
            ->where('auth.user.cookies', null));
});

test('a user can save french or spanish', function (string $locale) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('preferences.update'), ['locale' => $locale])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('preferences.edit'));

    expect($user->fresh()->locale)->toBe($locale);

    $this->actingAs($user)
        ->get(route('preferences.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('locale', $locale));
})->with(['fr', 'es']);

test('an unsupported language is rejected', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('preferences.edit'))
        ->patch(route('preferences.update'), ['locale' => 'de'])
        ->assertRedirect(route('preferences.edit'))
        ->assertSessionHasErrors('locale');

    expect($user->fresh()->locale)->toBeNull();
});

test('a guest cannot change the language', function () {
    $this->patch(route('preferences.update'), ['locale' => 'fr'])
        ->assertRedirect(route('login'));
});

test('an unsupported language query does not replace the saved language', function () {
    $user = User::factory()->create(['locale' => 'fr']);

    $this->actingAs($user)
        ->get(route('preferences.edit', ['lang' => 'de']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('locale', 'fr'));
});

test('the old appearance address opens preferences', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/settings/appearance')
        ->assertRedirect('/settings/preferences');
});
