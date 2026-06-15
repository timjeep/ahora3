<?php

use App\Models\Microwave;

test('microwave role label maps main and diversity', function () {
    expect((new Microwave(['role' => Microwave::ROLE_MAIN]))->roleLabel())->toBe('MAIN')
        ->and((new Microwave(['role' => Microwave::ROLE_DIVERSITY]))->roleLabel())->toBe('DIV')
        ->and((new Microwave(['role' => null]))->roleLabel())->toBe('—');
});

test('microwave valid role keys', function () {
    expect(Microwave::validRoleKeys())->toBe(['main', 'diversity']);
});
