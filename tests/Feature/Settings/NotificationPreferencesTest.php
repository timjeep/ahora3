<?php

use App\Models\Notification;
use App\Models\NotificationPreference;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('notification settings show contractor types that match permissions', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['job.do']);

    $this->actingAs($user)
        ->get(route('notifications.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/Notifications')
            ->where('level', Role::LEVEL_CONTRACTOR)
            ->has('types.job_assigned')
            ->missing('types.job_started')
            ->where('preferences.job_assigned', true));
});

test('notification settings show manager job types', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['job.view', 'job.edit', 'report.view']);

    $this->actingAs($user)
        ->get(route('notifications.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/Notifications')
            ->has('types.job_started')
            ->has('types.job_completed')
            ->has('types.report_ready'));
});

test('notification settings show client types', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CLIENT, ['job.view', 'report.view']);

    $this->actingAs($user)
        ->get(route('notifications.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/Notifications')
            ->where('level', Role::LEVEL_CLIENT)
            ->has('types.job_completed')
            ->has('types.report_ready')
            ->missing('types.job_assigned'));
});

test('super admins see organization notification types in admin mode', function () {
    $admin = User::factory()->create(['super_role' => User::SUPERADMIN]);

    $this->actingAs($admin)
        ->withSession(['ui.mode' => 'admin'])
        ->get(route('notifications.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/Notifications')
            ->where('level', Role::LEVEL_ADMIN)
            ->has('types.invitation_accepted')
            ->has('types.organization_created')
            ->missing('types.job_assigned'));
});

test('a user can save notification preferences for their current context', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['job.view', 'job.edit']);

    $this->actingAs($user)
        ->patch(route('notifications.update'), [
            'preferences' => [
                'job_assigned' => true,
                'job_started' => false,
                'job_completed' => true,
                'job_cancelled' => false,
                'report_ready' => true,
                'report_approved' => false,
                'report_refused' => false,
            ],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('notifications.edit'));

    expect(NotificationPreference::getPreferences($user->id, Notification::TYPE_JOB_STARTED, Role::LEVEL_CONTRACTOR)?->web_enabled)
        ->toBeFalse()
        ->and(NotificationPreference::getPreferences($user->id, Notification::TYPE_JOB_COMPLETED, Role::LEVEL_CONTRACTOR)?->web_enabled)
        ->toBeTrue();
});

test('a user cannot save a notification type that is unavailable to them', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['job.do']);

    $this->actingAs($user)
        ->from(route('notifications.edit'))
        ->patch(route('notifications.update'), [
            'preferences' => [
                'job_assigned' => true,
                'job_started' => true,
            ],
        ])
        ->assertRedirect(route('notifications.edit'))
        ->assertSessionHasErrors('preferences');
});

test('a guest cannot view notification settings', function () {
    $this->get(route('notifications.edit'))
        ->assertRedirect(route('login'));
});
