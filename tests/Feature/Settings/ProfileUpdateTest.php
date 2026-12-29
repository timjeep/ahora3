<?php

use App\Models\Country;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    expect($user->email)->toBe('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('user can delete their account', function () {
    Country::query()->create([
        'code' => 'US',
        'name' => 'United States',
    ]);

    $user = User::factory()->withTwoFactor()->create([
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'timezone' => 'America/New_York',
        'country_code' => 'US',
        'locale' => 'en',
        'google_id' => 'google-123',
        'apple_id' => 'apple-123',
        'microsoft_id' => 'microsoft-123',
        'facebook_id' => 'facebook-123',
        'cookies' => 'all',
        'lastlogin_at' => now(),
    ]);

    DB::table('password_reset_tokens')->insert([
        'email' => 'jane@example.com',
        'token' => 'reset-token',
        'created_at' => now(),
    ]);

    $user->passkeys()->create([
        'name' => 'MacBook Pro',
        'credential_id' => 'credential-jane',
        'credential' => ['aaguid' => '00000000-0000-0000-0000-000000000000'],
    ]);

    DB::table('sessions')->insert([
        'id' => 'session-1',
        'user_id' => $user->id,
        'ip_address' => '203.0.113.10',
        'user_agent' => 'Test Browser',
        'payload' => 'personal',
        'last_activity' => time(),
    ]);

    $response = $this
        ->actingAs($user)
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect(User::query()->find($user->id))->toBeNull();

    $deleted = User::withTrashed()->find($user->id);

    expect($deleted)->not->toBeNull()
        ->and($deleted->trashed())->toBeTrue()
        ->and($deleted->name)->toBe(User::DELETED_NAME)
        ->and($deleted->email)->toBeNull()
        ->and($deleted->password)->toBeNull()
        ->and($deleted->email_verified_at)->toBeNull()
        ->and($deleted->remember_token)->toBeNull()
        ->and($deleted->two_factor_secret)->toBeNull()
        ->and($deleted->two_factor_recovery_codes)->toBeNull()
        ->and($deleted->two_factor_confirmed_at)->toBeNull()
        ->and($deleted->google_id)->toBeNull()
        ->and($deleted->apple_id)->toBeNull()
        ->and($deleted->microsoft_id)->toBeNull()
        ->and($deleted->facebook_id)->toBeNull()
        ->and($deleted->timezone)->toBeNull()
        ->and($deleted->country_code)->toBeNull()
        ->and($deleted->locale)->toBeNull()
        ->and($deleted->cookies)->toBeNull()
        ->and($deleted->lastlogin_at)->toBeNull()
        ->and(DB::table('password_reset_tokens')->where('email', 'jane@example.com')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(DB::table('passkeys')->where('user_id', $user->id)->exists())->toBeFalse();
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh())->not->toBeNull();
});
