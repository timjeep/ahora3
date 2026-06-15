<?php

use App\Models\Antenna;
use App\Models\Microwave;

test('equipment status labels match legacy values', function () {
    $antenna = new Antenna(['status' => Antenna::STATUS_ACTIVE]);

    expect($antenna->statusLabel())->toBe('Active')
        ->and($antenna->status_label)->toBe('Active');
});

test('microwave includes not present status', function () {
    $microwave = new Microwave(['status' => Microwave::STATUS_NOTPRESENT]);

    expect($microwave->statusLabel())->toBe('Not Present');
});
