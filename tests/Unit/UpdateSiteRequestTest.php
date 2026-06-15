<?php

use App\Http\Requests\UpdateSiteRequest;
use Illuminate\Http\Request;

test('update site request normalizes smart select payloads', function () {
    $request = UpdateSiteRequest::createFrom(
        Request::create('/site/test-id', 'PUT', [
            'owner_id' => ['id' => 'owner-uuid'],
            'colocate_ids' => [
                ['id' => 'colocate-uuid-1'],
                ['id' => 'colocate-uuid-2'],
            ],
        ]),
    );

    $request->setContainer(app());

    $prepare = new ReflectionMethod(UpdateSiteRequest::class, 'prepareForValidation');
    $prepare->setAccessible(true);
    $prepare->invoke($request);

    expect($request->input('owner_id'))->toBe('owner-uuid')
        ->and($request->input('colocate_ids'))->toBe(['colocate-uuid-1', 'colocate-uuid-2']);
});
