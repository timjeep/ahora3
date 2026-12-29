<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

test('permission checks follow the active organization', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['form.edit', 'job.view']);

    expect($user->hasPermission('form.edit'))->toBeTrue()
        ->and($user->hasPermission('contractor.form.edit'))->toBeTrue()
        ->and($user->hasPermission('client.form.edit'))->toBeFalse()
        ->and($user->hasPermission('quote.edit'))->toBeFalse()
        ->and($user->getPermissions())->toContain('contractor.form.edit')
        ->and($user->getPermissions())->not->toContain('client.form.edit');
});

test('a user without a role assignment has no permissions', function () {
    $user = User::factory()->create();

    expect($user->hasPermission('form.view'))->toBeFalse()
        ->and($user->isAuthorized('contractor'))->toBeFalse();
});

test('route authorization matches the active organization mode', function () {
    [$contractorUser] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['dashboard.view']);
    [$clientUser] = makeOrganizationUser(Role::LEVEL_CLIENT, ['dashboard.view']);

    $request = Request::create('/contractor/dashboard', 'GET');
    $route = Route::getRoutes()->match($request);
    $request->setRouteResolver(fn () => $route);
    app()->instance('request', $request);

    expect($contractorUser->isAuthorized('contractor'))->toBeTrue()
        ->and($contractorUser->isAuthorized('client'))->toBeFalse()
        ->and($clientUser->isAuthorized('contractor'))->toBeFalse()
        ->and($clientUser->isAuthorized('admin'))->toBeFalse();
});

test('super admins keep every permission', function () {
    $user = User::factory()->create(['super_role' => User::SUPERADMIN]);

    expect($user->hasPermission('form.edit'))->toBeTrue()
        ->and($user->isAuthorized('admin'))->toBeTrue();
});
