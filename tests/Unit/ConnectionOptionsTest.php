<?php

use App\Models\Connection;

test('connection discoverable and visibility selects define expected keys', function () {
    expect(Connection::$discoverableSelect)->toHaveKeys(['none', 'name']);
    expect(Connection::$visibilitySelect)->toHaveKeys(['name', 'contact_email', 'contact_phone']);
});
