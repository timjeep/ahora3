<?php

use App\Models\Country;
use App\Models\Invitation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('only a super admin can edit a super admin account', function () {
    [$manager, $contractor] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['user.edit', 'user.invite']);
    $roleId = $manager->roleAssignments()->first()->role_id;

    Country::query()->create([
        'code' => 'US',
        'name' => 'United States',
    ]);

    $superAdmin = User::factory()->create([
        'name' => 'Ada Admin',
        'email' => 'ada@example.com',
        'super_role' => User::SUPERADMIN,
        'country_code' => 'US',
        'timezone' => 'UTC',
        'units' => 'metric',
    ]);

    $member = User::factory()->create([
        'name' => 'Member',
        'country_code' => 'US',
        'timezone' => 'UTC',
        'units' => 'metric',
    ]);
    $member->roleAssignments()->create([
        'role_id' => $roleId,
        'roleable_type' => $contractor::class,
        'roleable_id' => $contractor->id,
    ]);

    $this->actingAs($manager)
        ->get(route('user.edit', $superAdmin))
        ->assertForbidden();

    $this->actingAs($manager)
        ->put(route('user.update', $superAdmin), [
            'name' => 'Changed',
            'email' => 'changed@example.com',
        ])
        ->assertForbidden();

    $this->actingAs($manager)
        ->delete(route('user.delete', $superAdmin))
        ->assertForbidden();

    $this->actingAs($manager)
        ->post(route('user.sendResetPassword', $superAdmin))
        ->assertForbidden();

    $this->actingAs($manager)
        ->from(route('user.invite'))
        ->post(route('user.invite.create'), [
            'email' => $superAdmin->email,
            'role_id' => $roleId,
        ])
        ->assertSessionHasErrors('email');

    expect($superAdmin->fresh()->name)->toBe('Ada Admin')
        ->and($superAdmin->fresh()->trashed())->toBeFalse()
        ->and(Invitation::query()->where('email', $superAdmin->email)->exists())->toBeFalse();

    $this->actingAs($manager)
        ->put(route('user.update', $member), [
            'name' => 'Updated Member',
            'email' => $member->email,
            'country_code' => 'US',
            'timezone' => 'UTC',
            'units' => 'metric',
            'role_id' => $roleId,
        ])
        ->assertRedirect(route('user.list'));

    expect($member->fresh()->name)->toBe('Updated Member');
});

test('an admin can soft delete restore and erase personal information', function () {
    $admin = User::factory()->create(['super_role' => User::SUPERADMIN]);
    $member = User::factory()->create([
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'timezone' => 'America/New_York',
        'disabled_at' => now(),
    ]);

    $this->actingAs($admin)
        ->post(route('admin.user.erase-personal-information', $member))
        ->assertStatus(422);

    expect($member->fresh()->email)->toBe('jane@example.com');

    $this->actingAs($admin)
        ->delete(route('admin.user.delete', $member))
        ->assertRedirect(route('admin.user.list'));

    $deleted = User::withTrashed()->find($member->id);

    expect($deleted->trashed())->toBeTrue()
        ->and($deleted->email)->toBe('jane@example.com')
        ->and($deleted->name)->toBe('Jane Doe');

    $listed = $this->actingAs($admin)
        ->getJson(route('admin.user.data'))
        ->assertOk()
        ->json('data');

    $row = collect($listed)->firstWhere('id', $member->id);

    expect($row['deleted_at'])->not->toBeNull()
        ->and($row['disabled_at'])->not->toBeNull()
        ->and($row['email'])->toBe('jane@example.com');

    $this->actingAs($admin)
        ->post(route('admin.user.restore', $member))
        ->assertRedirect(route('admin.user.list'));

    expect($member->fresh()->trashed())->toBeFalse()
        ->and($member->fresh()->email)->toBe('jane@example.com');

    $member->delete();

    $this->actingAs($admin)
        ->post(route('admin.user.erase-personal-information', $member))
        ->assertRedirect(route('admin.user.edit', $member));

    $erased = User::withTrashed()->find($member->id);

    expect($erased->trashed())->toBeTrue()
        ->and($erased->name)->toBe(User::DELETED_NAME)
        ->and($erased->email)->toBeNull()
        ->and($erased->password)->toBeNull()
        ->and($erased->timezone)->toBeNull();
});

test('a regular user cannot erase personal information from the admin user page', function () {
    [$manager] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['user.edit']);
    $member = User::factory()->create();
    $member->delete();

    $this->actingAs($manager)
        ->post(route('admin.user.erase-personal-information', $member))
        ->assertUnauthorized();

    expect(User::withTrashed()->find($member->id)->email)->toBe($member->email);
});
