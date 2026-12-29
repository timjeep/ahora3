<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Contractor;
use App\Models\Notification;
use App\Models\NotificationPreference;
use App\Models\NotificationUser;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\Surveyor;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    /**
     * Create and send a notification
     */
    public function createAndSend(
        string $type,
        string $title,
        string $message,
        array $data = [],
        array $options = []
    ): ?Notification {
        try {
            // Create the notification
            $notification = $this->createNotification($type, $title, $message, $data, $options);

            if (! $notification) {
                return null;
            }

            // Send to users
            $this->sendToUsers($notification);

            return $notification;
        } catch (\Exception $e) {
            Log::error('Failed to create and send notification', [
                'type' => $type,
                'title' => $title,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return null;
        }
    }

    /**
     * Create a notification without sending
     */
    public function createNotification(
        string $type,
        string $title,
        string $message,
        array $data = [],
        array $options = []
    ): ?Notification {
        try {
            $notification = Notification::create([
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'data' => $data,
                'icon' => $options['icon'] ?? $this->getDefaultIcon($type),
                'priority' => $options['priority'] ?? Notification::PRIORITY_NORMAL,
            ]);

            return $notification;
        } catch (\Exception $e) {
            Log::error('Failed to create notification', [
                'type' => $type,
                'title' => $title,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Send notification to users
     */
    public function sendToUsers(Notification $notification): void
    {
        $users = $this->getTargetUsers($notification);

        foreach ($users as $user) {
            $this->sendToUser($notification, $user);
        }
    }

    /**
     * Create and send a notification to an explicit user collection.
     *
     * @param  Collection<int, User>  $users
     */
    public function createAndSendToUsers(
        Collection $users,
        string $type,
        string $title,
        string $message,
        array $data = [],
        array $options = [],
        ?string $preferenceLevel = null
    ): ?Notification {
        try {
            $notification = $this->createNotification($type, $title, $message, $data, $options);

            if (! $notification) {
                return null;
            }

            $users
                ->unique('id')
                ->each(function (User $user) use ($notification, $preferenceLevel): void {
                    $this->sendToUser($notification, $user, $preferenceLevel);
                });

            return $notification;
        } catch (\Exception $e) {
            Log::error('Failed to create and send targeted notification', [
                'type' => $type,
                'title' => $title,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return null;
        }
    }

    /**
     * Send notification to a specific user
     */
    public function sendToUser(Notification $notification, User $user, ?string $preferenceLevel = null): void
    {
        // Resolve preference by explicit level first, then user context, then global.
        $preferences = $this->resolveUserPreference($notification, $user, $preferenceLevel);

        // If preferences exist and user doesn't want this notification, skip
        if ($preferences && ! $preferences->wantsNotification($notification->type)) {
            return;
        }

        // Create user notification record
        $userNotification = NotificationUser::create([
            'user_id' => $user->id,
            'notification_id' => $notification->id,
        ]);

        // Get channels to send to (use preferences if exist, otherwise use defaults)
        if ($preferences) {
            $channels = $preferences->getEnabledChannels();
        } else {
            // Default to Web notifications if no preferences set.
            $channels = ['web'];
        }

        foreach ($channels as $channel) {
            $this->sendViaChannel($userNotification, $channel);
        }
    }

    protected function resolveUserPreference(Notification $notification, User $user, ?string $preferenceLevel = null): ?NotificationPreference
    {
        $levels = array_values(array_unique(array_filter([
            $preferenceLevel,
            $this->safeUserLevel($user),
        ])));

        foreach ($levels as $level) {
            $preferences = NotificationPreference::getPreferences($user->id, $notification->type, $level);
            if ($preferences) {
                return $preferences;
            }
        }

        return NotificationPreference::getPreferences($user->id, $notification->type, null);
    }

    protected function safeUserLevel(User $user): ?string
    {
        try {
            return $user->level();
        } catch (\Throwable) {
            return null;
        }
    }

    public function resolvePreferenceLevelForEntity(Model $entity): ?string
    {
        try {
            return Role::slugForClass(get_class($entity));
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Send notification via specific channel
     */
    public function sendViaChannel(NotificationUser $userNotification, string $channel): void
    {
        try {
            switch ($channel) {
                case 'email':
                    $this->sendEmail($userNotification);
                    break;
                case 'mobile':
                    $this->sendMobile($userNotification);
                    break;
                case 'web':
                    // Web notifications are represented by notification_user rows.
                    break;
                case 'sms':
                    // SMS is not implemented yet.
                    break;
                default:
                    Log::warning("Unknown notification channel: {$channel}");
                    break;
            }
        } catch (\Exception $e) {
            Log::error("Failed to send notification via {$channel}", [
                'user_notification_id' => $userNotification->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Get target users for a notification
     */
    protected function getTargetUsers(Notification $notification): \Illuminate\Database\Eloquent\Collection
    {
        // Targeting rules are not finalized yet; return no users by default.
        return User::query()->whereRaw('1 = 0')->get();
    }

    /**
     * Send email notification
     */
    protected function sendEmail(NotificationUser $userNotification): void
    {
        Log::info('Email notification sent', [
            'user_id' => $userNotification->user_id,
            'notification_id' => $userNotification->notification_id,
        ]);
    }

    /**
     * Send mobile notification
     */
    protected function sendMobile(NotificationUser $userNotification): void
    {
        Log::info('Mobile notification sent', [
            'user_id' => $userNotification->user_id,
            'notification_id' => $userNotification->notification_id,
        ]);
    }

    /**
     * Send SMS notification
     */
    protected function sendSms(NotificationUser $userNotification): void
    {
        Log::info('SMS notification sent', [
            'user_id' => $userNotification->user_id,
            'notification_id' => $userNotification->notification_id,
        ]);
    }

    /**
     * Get default icon for notification type
     */
    protected function getDefaultIcon(string $type): string
    {
        return match ($type) {
            Notification::TYPE_CONNECTION_REQUEST => 'users',
            Notification::TYPE_CONNECTION_ACCEPTED => 'check-circle',
            Notification::TYPE_JOB_ASSIGNED => 'bell',
            Notification::TYPE_JOB_STARTED => 'play-circle',
            Notification::TYPE_JOB_COMPLETED => 'check-circle',
            Notification::TYPE_JOB_CANCELLED => 'x-circle',
            Notification::TYPE_REPORT_CREATED => 'bell',
            Notification::TYPE_REPORT_READY => 'check-circle',
            Notification::TYPE_REPORT_APPROVED => 'check-circle',
            Notification::TYPE_REPORT_REFUSED => 'alert-triangle',
            Notification::TYPE_INVITATION_ACCEPTED => 'users',
            Notification::TYPE_ORGANIZATION_CREATED => 'users',
            Notification::TYPE_PROJECT_REQUESTED => 'bell',
            Notification::TYPE_SURVEY_QUOTE_READY => 'check-circle',
            Notification::TYPE_SURVEY_QUOTE_ACCEPTED => 'check-circle',
            default => 'bell'
        };
    }

    /**
     * Get default color for notification type
     */
    protected function getDefaultColor(string $type): string
    {
        return 'blue';
    }

    /**
     * Limit in-app notification rows to the current org/role (client, contractor, surveyor, etc.).
     */
    public function applyRoleScopeToUserNotificationQuery(Builder $query, User $user): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }
        $roleable = $user->effectiveRoleable();
        if (! $roleable) {
            return;
        }
        $query->whereHas('notification', function (Builder $n) use ($roleable) {
            $this->constrainNotificationQueryToRoleable($n, $roleable);
        });
    }

    /**
     * @param  Builder<Notification>  $n
     */
    protected function constrainNotificationQueryToRoleable(Builder $n, Model $roleable): void
    {
        if ($roleable instanceof Client) {
            $id = $roleable->id;
            $n->where(function (Builder $w) use ($id) {
                $w->whereNull('data->client_id')
                    ->orWhere('data->client_id', $id);
            });

            return;
        }
        if ($roleable instanceof Contractor) {
            $id = $roleable->id;
            $n->where(function (Builder $w) use ($id) {
                $w->whereNull('data->contractor_id')
                    ->orWhere('data->contractor_id', $id);
            });

            return;
        }
        if ($roleable instanceof Surveyor) {
            $id = $roleable->id;
            $n->where(function (Builder $w) use ($id) {
                $w->whereNull('data->surveyor_id')
                    ->orWhere('data->surveyor_id', $id);
            });

            return;
        }
        if ($roleable instanceof Supplier) {
            $id = $roleable->id;
            $n->where(function (Builder $w) use ($id) {
                $w->whereNull('data->supplier_id')
                    ->orWhere('data->supplier_id', $id);
            });
        }
    }

    /**
     * Get user's notifications
     */
    public function getUserNotifications(User $user, array $filters = []): LengthAwarePaginator
    {
        $query = NotificationUser::forUser($user->id)
            ->with('notification');

        $this->applyRoleScopeToUserNotificationQuery($query, $user);

        // Apply status filter (read/unread/dismissed/all)
        if (isset($filters['status']) && $filters['status'] !== '' && $filters['status'] !== 'all') {
            switch ($filters['status']) {
                case 'unread':
                    $query->unread()->active();
                    break;
                case 'read':
                    $query->read()->active();
                    break;
                case 'dismissed':
                    $query->dismissed();
                    break;
            }
        } elseif (! isset($filters['status']) || $filters['status'] === '') {
            // Default when no status filter: show only active (non-dismissed) notifications
            $query->active();
        }
        // If status === 'all', don't apply any status filter (shows everything)

        // Apply unread_only filter (deprecated, use status=unread instead)
        if (isset($filters['unread_only']) && $filters['unread_only']) {
            $query->unread();
        }

        if (isset($filters['type']) && $filters['type']) {
            $query->ofType($filters['type']);
        }

        if (isset($filters['priority']) && $filters['priority']) {
            $query->whereHas('notification', function ($q) use ($filters) {
                $q->where('priority', $filters['priority']);
            });
        }

        if (isset($filters['recent_days']) && $filters['recent_days']) {
            $query->recent($filters['recent_days']);
        }

        return $query->orderBy('created_at', 'desc')
            ->paginate($filters['per_page'] ?? 20);
    }

    /**
     * Mark notification as read
     */
    public function markAsRead(string $userId, string $userNotificationId): bool
    {
        $userNotification = NotificationUser::forUser($userId)
            ->where('id', $userNotificationId)
            ->first();

        if (! $userNotification) {
            return false;
        }

        $userNotification->markAsRead();

        return true;
    }

    /**
     * Mark notification as unread
     */
    public function markAsUnread(string $userId, string $userNotificationId): bool
    {
        $userNotification = NotificationUser::forUser($userId)
            ->where('id', $userNotificationId)
            ->first();

        if (! $userNotification) {
            return false;
        }

        $userNotification->markAsUnread();

        return true;
    }

    /**
     * Dismiss notification
     */
    public function dismiss(string $userId, string $userNotificationId): bool
    {
        $userNotification = NotificationUser::forUser($userId)
            ->where('id', $userNotificationId)
            ->first();

        if (! $userNotification) {
            return false;
        }

        $userNotification->dismiss();

        return true;
    }

    /**
     * Mark all notifications as read for user
     */
    public function markAllAsRead(User $user): int
    {
        $query = NotificationUser::forUser($user->id)
            ->unread();
        $this->applyRoleScopeToUserNotificationQuery($query, $user);

        return $query->update([
            'read_at' => now(),
        ]);
    }

    /**
     * Get unread count for user
     */
    public function getUnreadCount(User $user): int
    {
        $query = NotificationUser::forUser($user->id)
            ->unread()
            ->active();
        $this->applyRoleScopeToUserNotificationQuery($query, $user);

        return $query->count();
    }

    /**
     * Clean up old notifications
     */
    public function cleanup(int $daysOld = 30): int
    {
        $cutoffDate = now()->subDays($daysOld);

        return NotificationUser::where('created_at', '<', $cutoffDate)
            ->dismissed()
            ->delete();
    }
}
