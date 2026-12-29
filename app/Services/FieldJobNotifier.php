<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Contractor;
use App\Models\FieldJob;
use App\Models\Notification;
use App\Models\Role;
use App\Models\User;
use App\Support\NotificationCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class FieldJobNotifier
{
    public function __construct(private NotificationService $notifications) {}

    /**
     * @param  list<string>  $assigneeIds
     */
    public function assigned(FieldJob $job, array $assigneeIds, ?User $actor = null): void
    {
        if ($assigneeIds === []) {
            return;
        }

        $users = User::query()->whereIn('id', $assigneeIds)->get();

        $this->send(
            $job,
            $users,
            Notification::TYPE_JOB_ASSIGNED,
            __('settings.notification_types.job_assigned'),
            $job->name.' was assigned to you.',
            Role::LEVEL_CONTRACTOR,
            $job->contractor,
            $actor,
            route('job.work', $job),
        );
    }

    public function started(FieldJob $job, ?User $actor = null): void
    {
        $this->notifyWatchers(
            $job,
            Notification::TYPE_JOB_STARTED,
            __('settings.notification_types.job_started'),
            $job->name.' has started.',
            $actor,
        );
    }

    public function completed(FieldJob $job, ?User $actor = null): void
    {
        $this->notifyWatchers(
            $job,
            Notification::TYPE_JOB_COMPLETED,
            __('settings.notification_types.job_completed'),
            $job->name.' is complete.',
            $actor,
        );
    }

    public function cancelled(FieldJob $job, ?User $actor = null): void
    {
        $this->notifyWatchers(
            $job,
            Notification::TYPE_JOB_CANCELLED,
            __('settings.notification_types.job_cancelled'),
            $job->name.' was cancelled.',
            $actor,
        );
    }

    public function reportReady(FieldJob $job, ?User $actor = null): void
    {
        $this->notifyWatchers(
            $job,
            Notification::TYPE_REPORT_READY,
            __('settings.notification_types.report_ready'),
            $job->name.' is ready for review.',
            $actor,
            route('job.report', $job),
        );
    }

    public function reportApproved(FieldJob $job, ?User $actor = null): void
    {
        $this->send(
            $job,
            $this->organizationUsers($job->contractor),
            Notification::TYPE_REPORT_APPROVED,
            __('settings.notification_types.report_approved'),
            $job->name.' was approved.',
            Role::LEVEL_CONTRACTOR,
            $job->contractor,
            $actor,
            route('job.report', $job),
        );
    }

    public function reportRefused(FieldJob $job, ?User $actor = null): void
    {
        $this->send(
            $job,
            $this->organizationUsers($job->contractor),
            Notification::TYPE_REPORT_REFUSED,
            __('settings.notification_types.report_refused'),
            $job->name.' was refused.',
            Role::LEVEL_CONTRACTOR,
            $job->contractor,
            $actor,
            route('job.report', $job),
        );
    }

    private function notifyWatchers(
        FieldJob $job,
        string $type,
        string $title,
        string $message,
        ?User $actor,
        ?string $url = null,
    ): void {
        $url ??= route('job.edit', $job);

        $this->send(
            $job,
            $this->organizationUsers($job->contractor),
            $type,
            $title,
            $message,
            Role::LEVEL_CONTRACTOR,
            $job->contractor,
            $actor,
            $url,
        );

        if ($job->client) {
            $this->send(
                $job,
                $this->organizationUsers($job->client),
                $type,
                $title,
                $message,
                Role::LEVEL_CLIENT,
                $job->client,
                $actor,
                $url,
            );
        }
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private function send(
        FieldJob $job,
        Collection $users,
        string $type,
        string $title,
        string $message,
        string $level,
        ?Model $organization,
        ?User $actor,
        string $url,
    ): void {
        if (! $organization) {
            return;
        }

        $recipients = $users
            ->unique('id')
            ->reject(fn (User $user): bool => $actor !== null && $user->id === $actor->id)
            ->filter(fn (User $user): bool => NotificationCatalog::userIsEligible($user, $type, $level, $organization))
            ->values();

        if ($recipients->isEmpty()) {
            return;
        }

        $this->notifications->createAndSendToUsers(
            $recipients,
            $type,
            $title,
            $message,
            [
                'field_job_id' => $job->id,
                'contractor_id' => $job->contractor_id,
                'client_id' => $job->client_id,
                'url' => $url,
                'web' => ['url' => $url],
            ],
            [],
            $level,
        );
    }

    /**
     * @return Collection<int, User>
     */
    private function organizationUsers(Contractor|Client|null $organization): Collection
    {
        if (! $organization) {
            return collect();
        }

        return $organization->users()->get();
    }
}
