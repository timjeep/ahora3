<?php

use App\Models\Notification;
use App\Models\Role;
use App\Support\NotificationCatalog;

test('notification types are grouped by admin contractor and client context', function () {
    $definitions = NotificationCatalog::definitions();

    expect($definitions)->toHaveKeys([
        Role::LEVEL_ADMIN,
        Role::LEVEL_CONTRACTOR,
        Role::LEVEL_CLIENT,
    ])
        ->and($definitions[Role::LEVEL_CONTRACTOR])->toHaveKey(Notification::TYPE_JOB_ASSIGNED)
        ->and($definitions[Role::LEVEL_CONTRACTOR][Notification::TYPE_JOB_STARTED]['permissions'])->toContain('job.view')
        ->and($definitions[Role::LEVEL_CLIENT])->not->toHaveKey(Notification::TYPE_JOB_ASSIGNED)
        ->and($definitions[Role::LEVEL_ADMIN])->toHaveKey(Notification::TYPE_ORGANIZATION_CREATED);
});
