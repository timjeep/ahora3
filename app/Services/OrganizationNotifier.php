<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Contractor;
use App\Models\Invitation;
use App\Models\Notification;
use App\Models\Role;
use App\Models\User;
use App\Support\NotificationCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class OrganizationNotifier
{
    public function __construct(private NotificationService $notifications) {}

    public function invitationAccepted(Invitation $invitation, User $acceptedUser): void
    {
        $organization = $invitation->invitable;
        $level = $this->levelFor($organization);
        $recipients = collect();

        if ($invitation->inviter) {
            $recipients->push($invitation->inviter);
        }

        if ($organization && method_exists($organization, 'users')) {
            $recipients = $recipients->merge($organization->users()->get());
        }

        $recipients = $recipients->merge(
            User::query()->where('super_role', User::SUPERADMIN)->get()
        );

        $this->send(
            $recipients,
            Notification::TYPE_INVITATION_ACCEPTED,
            __('settings.notification_types.invitation_accepted'),
            $acceptedUser->name.' joined '.($organization?->name ?? 'the organization').'.',
            $level,
            $organization,
            $acceptedUser,
            [
                'invitation_id' => $invitation->id,
                'user_id' => $acceptedUser->id,
                'contractor_id' => $organization instanceof Contractor ? $organization->id : null,
                'client_id' => $organization instanceof Client ? $organization->id : null,
            ],
        );
    }

    public function organizationCreated(Model $organization, ?User $actor = null): void
    {
        $admins = User::query()->where('super_role', User::SUPERADMIN)->get();

        $this->send(
            $admins,
            Notification::TYPE_ORGANIZATION_CREATED,
            __('settings.notification_types.organization_created'),
            $organization->name.' was created.',
            Role::LEVEL_ADMIN,
            null,
            $actor,
            [
                'organization_id' => $organization->getKey(),
                'organization_type' => $organization::class,
                'contractor_id' => $organization instanceof Contractor ? $organization->id : null,
                'client_id' => $organization instanceof Client ? $organization->id : null,
            ],
        );
    }

    /**
     * @param  Collection<int, User>  $users
     * @param  array<string, mixed>  $data
     */
    private function send(
        Collection $users,
        string $type,
        string $title,
        string $message,
        string $level,
        ?Model $organization,
        ?User $actor,
        array $data,
    ): void {
        $recipients = $users
            ->unique('id')
            ->reject(fn (User $user): bool => $actor !== null && $user->id === $actor->id)
            ->filter(function (User $user) use ($type, $level, $organization): bool {
                if ($user->isSuperAdmin()) {
                    return NotificationCatalog::userIsEligible($user, $type, Role::LEVEL_ADMIN)
                        || NotificationCatalog::userIsEligible($user, $type, $level, $organization);
                }

                return NotificationCatalog::userIsEligible($user, $type, $level, $organization);
            })
            ->values();

        if ($recipients->isEmpty()) {
            return;
        }

        $this->notifications->createAndSendToUsers(
            $recipients,
            $type,
            $title,
            $message,
            $data,
            [],
            $level,
        );
    }

    private function levelFor(?Model $organization): string
    {
        if (! $organization) {
            return Role::LEVEL_ADMIN;
        }

        try {
            return Role::slugForClass($organization::class);
        } catch (\InvalidArgumentException) {
            return Role::LEVEL_ADMIN;
        }
    }
}
