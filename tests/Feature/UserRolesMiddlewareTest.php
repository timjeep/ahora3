<?php

use App\Http\Middleware\UserRoles;
use App\Models\Client;
use App\Models\Contractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

test('an active session does not overwrite the saved organization', function () {
    [$user, $contractor, $client] = makeOrganizationUser();

    $user->forceFill([
        'current_roleable_type' => Client::class,
        'current_roleable_id' => $client->id,
    ])->save();

    $request = organizationRequest($user, Contractor::class, $contractor->id);
    $response = runUserRoles($request);

    expect($response->getContent())->toBe('ok')
        ->and($request->session()->get('current_roleable_id'))->toBe($contractor->id)
        ->and($user->current_roleable_id)->toBe($contractor->id)
        ->and($user->isDirty('current_roleable_id'))->toBeFalse()
        ->and($user->fresh()->current_roleable_id)->toBe($client->id);

    $user->name = 'Session User';
    $user->save();

    expect($user->fresh()->current_roleable_id)->toBe($client->id)
        ->and($user->fresh()->current_roleable_type)->toBe(Client::class);
});

test('a new session restores the saved organization', function () {
    [$user, $contractor] = makeOrganizationUser();

    $request = organizationRequest($user);
    $response = runUserRoles($request);

    expect($response->getContent())->toBe('ok')
        ->and($request->session()->get('current_roleable_type'))->toBe(Contractor::class)
        ->and($request->session()->get('current_roleable_id'))->toBe($contractor->id)
        ->and($user->fresh()->current_roleable_id)->toBe($contractor->id);
});

test('switching organization still saves it for the next login', function () {
    [$user, , $client] = makeOrganizationUser();

    $this->actingAs($user)->post(route('ui.mode'), [
        'mode' => 'client',
        'roleableType' => Client::class,
        'roleableId' => $client->id,
    ])->assertRedirect(route('client.dashboard'));

    expect($user->fresh()->current_roleable_type)->toBe(Client::class)
        ->and($user->fresh()->current_roleable_id)->toBe($client->id);
});

function organizationRequest($user, ?string $roleableType = null, ?string $roleableId = null): Request
{
    $request = Request::create('/contractor/dashboard', 'GET');
    $route = Route::getRoutes()->match($request);
    $request->setRouteResolver(fn () => $route);

    $session = app('session')->driver();
    $session->start();
    $request->setLaravelSession($session);

    if ($roleableType && $roleableId) {
        $session->put('current_roleable_type', $roleableType);
        $session->put('current_roleable_id', $roleableId);
    }

    auth()->login($user);
    app()->instance('request', $request);

    return $request;
}

function runUserRoles(Request $request)
{
    $environment = app()->environment();
    app()->instance('env', 'local');

    try {
        return app(UserRoles::class)->handle($request, fn () => response('ok'));
    } finally {
        app()->instance('env', $environment);
    }
}
