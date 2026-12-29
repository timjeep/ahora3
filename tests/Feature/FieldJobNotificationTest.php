<?php

use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Notification;
use App\Models\NotificationPreference;
use App\Models\NotificationUser;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Support\FormDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * @return array{0: User, 1: User, 2: User, 3: FieldJob}
 */
function fieldJobNotificationFixture(): array
{
    [$manager, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view',
    ]);

    $riggerRole = Role::query()->create([
        'name' => 'Rigger',
        'slug' => 'contractor-rigger',
        'permissions' => ['contractor.job.do'],
    ]);
    $rigger = User::factory()->create([
        'current_roleable_type' => $contractor::class,
        'current_roleable_id' => $contractor->id,
    ]);
    $rigger->roleAssignments()->create([
        'role_id' => $riggerRole->id,
        'roleable_type' => $contractor::class,
        'roleable_id' => $contractor->id,
    ]);

    $clientRole = Role::query()->create([
        'name' => 'Client viewer',
        'slug' => 'client-viewer',
        'permissions' => ['client.job.view', 'client.report.view'],
    ]);
    $clientUser = User::factory()->create([
        'current_roleable_type' => $client::class,
        'current_roleable_id' => $client->id,
    ]);
    $clientUser->roleAssignments()->create([
        'role_id' => $clientRole->id,
        'roleable_type' => $client::class,
        'roleable_id' => $client->id,
    ]);

    $form = $contractor->forms()->create([
        'name' => 'Notify form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize(FormDefinition::blank()),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Notify climb',
        'section_kinds' => ['site'],
    ]);
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'SITE-NOTIFY',
        'name' => 'Notify tower',
    ]);
    $job = $contractor->fieldJobs()->create([
        'name' => 'Notify visit',
        'client_id' => $client->id,
        'site_id' => $site->id,
        'task_template_id' => $task->id,
        'form_version_id' => $version->id,
        'status' => FieldJob::STATUS_CREATED,
        'assigned_on' => '2026-12-27',
    ]);
    $job->taskTemplates()->attach($task->id, [
        'form_version_id' => $version->id,
        'task_order' => 0,
    ]);

    return [$manager, $rigger, $clientUser, $job];
}

function userReceivedNotification(User $user, string $type): bool
{
    return NotificationUser::query()
        ->where('user_id', $user->id)
        ->whereHas('notification', fn ($query) => $query->where('type', $type))
        ->exists();
}

test('assigning a job notifies the rigger and not the manager who assigned it', function () {
    [$manager, $rigger, $clientUser, $job] = fieldJobNotificationFixture();

    $this->actingAs($manager)
        ->put(route('job.update', $job), [
            'name' => $job->name,
            'task_template_ids' => [$job->task_template_id],
            'assigned_on' => '2026-12-27',
            'site_id' => $job->site_id,
            'client_id' => $job->client_id,
            'assignee_ids' => [$rigger->id],
        ])
        ->assertRedirect(route('job.edit', $job));

    expect(userReceivedNotification($rigger, Notification::TYPE_JOB_ASSIGNED))->toBeTrue()
        ->and(userReceivedNotification($manager, Notification::TYPE_JOB_ASSIGNED))->toBeFalse()
        ->and(userReceivedNotification($clientUser, Notification::TYPE_JOB_ASSIGNED))->toBeFalse();
});

test('starting a job notifies managers and clients but not a rigger', function () {
    [$manager, $rigger, $clientUser, $job] = fieldJobNotificationFixture();
    $job->assignees()->attach($rigger->id);

    $watcher = User::factory()->create([
        'current_roleable_type' => $job->contractor::class,
        'current_roleable_id' => $job->contractor_id,
    ]);
    $watcher->roleAssignments()->create([
        'role_id' => $manager->currentRole()->id,
        'roleable_type' => $job->contractor::class,
        'roleable_id' => $job->contractor_id,
    ]);

    $this->actingAs($manager)
        ->post(route('job.status', $job), ['status' => FieldJob::STATUS_IN_PROGRESS])
        ->assertRedirect();

    expect(userReceivedNotification($watcher, Notification::TYPE_JOB_STARTED))->toBeTrue()
        ->and(userReceivedNotification($clientUser, Notification::TYPE_JOB_STARTED))->toBeTrue()
        ->and(userReceivedNotification($rigger, Notification::TYPE_JOB_STARTED))->toBeFalse()
        ->and(userReceivedNotification($manager, Notification::TYPE_JOB_STARTED))->toBeFalse();
});

test('completing a job notifies managers', function () {
    [$manager, $rigger, $clientUser, $job] = fieldJobNotificationFixture();

    $watcher = User::factory()->create([
        'current_roleable_type' => $job->contractor::class,
        'current_roleable_id' => $job->contractor_id,
    ]);
    $watcher->roleAssignments()->create([
        'role_id' => $manager->currentRole()->id,
        'roleable_type' => $job->contractor::class,
        'roleable_id' => $job->contractor_id,
    ]);

    $this->actingAs($manager)
        ->post(route('job.status', $job), ['status' => FieldJob::STATUS_COMPLETED])
        ->assertRedirect();

    expect(userReceivedNotification($watcher, Notification::TYPE_JOB_COMPLETED))->toBeTrue()
        ->and(userReceivedNotification($clientUser, Notification::TYPE_JOB_COMPLETED))->toBeTrue()
        ->and(userReceivedNotification($rigger, Notification::TYPE_JOB_COMPLETED))->toBeFalse();
});

test('a user who turns off a notification type does not receive it', function () {
    [$manager, $rigger, $clientUser, $job] = fieldJobNotificationFixture();

    $watcher = User::factory()->create([
        'current_roleable_type' => $job->contractor::class,
        'current_roleable_id' => $job->contractor_id,
    ]);
    $watcher->roleAssignments()->create([
        'role_id' => $manager->currentRole()->id,
        'roleable_type' => $job->contractor::class,
        'roleable_id' => $job->contractor_id,
    ]);

    NotificationPreference::setPreferences(
        $watcher->id,
        Notification::TYPE_JOB_STARTED,
        ['enabled' => false],
        Role::LEVEL_CONTRACTOR,
    );

    $this->actingAs($manager)
        ->post(route('job.status', $job), ['status' => FieldJob::STATUS_IN_PROGRESS])
        ->assertRedirect();

    expect(userReceivedNotification($watcher, Notification::TYPE_JOB_STARTED))->toBeFalse()
        ->and(userReceivedNotification($clientUser, Notification::TYPE_JOB_STARTED))->toBeTrue();
});
