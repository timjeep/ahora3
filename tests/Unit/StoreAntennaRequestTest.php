<?php

use App\Http\Requests\StoreAntennaRequest;

test('store antenna request requires core fields', function () {
    $request = new StoreAntennaRequest;
    $rules = $request->rules();

    expect($rules)->toHaveKeys(['identifier', 'sector', 'height', 'azimuth', 'status'])
        ->and($rules['sector'])->toContain('required')
        ->and($rules['height'])->toContain('required')
        ->and($rules['azimuth'])->toContain('required');
});
