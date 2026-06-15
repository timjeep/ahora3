<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Tests\TestCase;

uses(TestCase::class);

test('inertia middleware shares google maps configuration', function () {
    config([
        'services.google.mapkey' => 'test-map-key',
        'services.google.mapid' => 'test-map-id',
    ]);

    $middleware = new HandleInertiaRequests(app());
    $request = Request::create('/');
    $request->setLaravelSession(
        app('session.store'),
    );

    $shared = $middleware->share($request);

    expect($shared['google']['maps']['key'])->toBe('test-map-key')
        ->and($shared['google']['maps']['mapId'])->toBe('test-map-id');
});
