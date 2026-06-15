<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Models\NotificationPreference;
use App\Models\NotificationUser;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class NotificationController extends Controller
{
    protected $notificationService;

    public function __construct(NotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
    }

    public function notificationData(Request $request)
    {
        $user = $request->user();
        $filters = $request->only(['status', 'unread_only', 'type', 'priority', 'recent_days', 'per_page']);

        $notifications = $this->notificationService->getUserNotifications($user, $filters);

        return response()->json([
            'success' => true,
            'notifications' => $notifications->items(),
            'pagination' => [
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
                'per_page' => $notifications->perPage(),
                'from' => $notifications->firstItem(),
                'to' => $notifications->lastItem(),
                'total' => $notifications->total(),
            ],
            'unread_count' => $this->notificationService->getUnreadCount($user),
            'scope' => $this->scopePayload($request),
        ]);
    }

    /**
     * Get user's notifications
     */
    public function notifications(Request $request)
    {
        $user = $request->user();
        $filters = $request->only(['status', 'unread_only', 'type', 'priority', 'recent_days', 'per_page']);
        $level = $user->level();

        $notifications = $this->notificationService->getUserNotifications($user, $filters);

        // Return Inertia page for regular web requests and Inertia requests
        return Inertia::render('Notifications', [
            'types' => $level ? Notification::getAvailableTypes($level) : [],
            'priorities' => [
                Notification::PRIORITY_LOW,
                Notification::PRIORITY_NORMAL,
                Notification::PRIORITY_HIGH,
                Notification::PRIORITY_URGENT,
            ],
            'statuses' => ['all', 'unread', 'read', 'dismissed'],
            'notifications' => $notifications->items(),
            'pagination' => [
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
                'per_page' => $notifications->perPage(),
                'from' => $notifications->firstItem(),
                'to' => $notifications->lastItem(),
                'total' => $notifications->total(),
            ],
            'unread_count' => $this->notificationService->getUnreadCount($user),
            'scope' => $this->scopePayload($request),
        ]);
    }

    /**
     * Get unread count
     */
    public function unreadCount(Request $request)
    {
        $count = $this->notificationService->getUnreadCount($request->user());

        // Always return JSON for unread count (used by AJAX)
        return response()->json([
            'success' => true,
            'unread_count' => $count,
        ]);
    }

    /**
     * Mark notification as read
     */
    public function markAsRead(Request $request, $id)
    {
        $userId = Auth::id();
        $success = $this->notificationService->markAsRead($userId, $id);

        if ($success) {
            if ($request->ajax() || $request->wantsJson() || $request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Notification marked as read',
                ]);
            }

            return redirect()->back()->with('success', 'Notification marked as read');
        }

        if ($request->ajax() || $request->wantsJson() || $request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => 'Notification not found',
            ], 404);
        }

        return redirect()->back()->with('error', 'Notification not found');
    }

    /**
     * Mark notification as unread
     */
    public function markAsUnread(Request $request, $id)
    {
        $userId = Auth::id();
        $success = $this->notificationService->markAsUnread($userId, $id);

        if ($success) {
            if ($request->ajax() || $request->wantsJson() || $request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Notification marked as unread',
                ]);
            }

            return redirect()->back()->with('success', 'Notification marked as unread');
        }

        if ($request->ajax() || $request->wantsJson() || $request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => 'Notification not found',
            ], 404);
        }

        return redirect()->back()->with('error', 'Notification not found');
    }

    /**
     * Dismiss notification
     */
    public function dismiss(Request $request, $id)
    {
        $userId = Auth::id();
        $success = $this->notificationService->dismiss($userId, $id);

        if ($success) {
            if ($request->ajax() || $request->wantsJson() || $request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Notification dismissed',
                ]);
            }

            return redirect()->back()->with('success', 'Notification dismissed');
        }

        if ($request->ajax() || $request->wantsJson() || $request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => 'Notification not found',
            ], 404);
        }

        return redirect()->back()->with('error', 'Notification not found');
    }

    /**
     * Mark all notifications as read
     */
    public function markAllAsRead(Request $request)
    {
        $count = $this->notificationService->markAllAsRead($request->user());

        if ($request->ajax() || $request->wantsJson() || $request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Marked {$count} notifications as read",
            ]);
        }

        return redirect()->back()->with('success', "Marked {$count} notifications as read");
    }

    /**
     * Get notification preferences
     */
    public function getPreferences(Request $request)
    {
        $userId = Auth::id();
        $level = Auth::user()->level();
        $preferences = NotificationPreference::getUserPreferences($userId, $level);

        // Get available notification types
        $availableTypes = $level ? Notification::getAvailableTypes($level) : [];

        // Ensure all types have preferences
        foreach ($availableTypes as $type => $name) {
            if (! isset($preferences[$type])) {
                $preferences[$type] = NotificationPreference::getDefaultPreferences($type);
            }
        }

        // If this is an AJAX/API request (axios, fetch, etc) but NOT an Inertia request, return JSON
        if (! $request->header('X-Inertia') && ($request->ajax() || $request->wantsJson() || $request->expectsJson())) {
            return response()->json([
                'success' => true,
                'preferences' => $preferences,
                'available_types' => $availableTypes,
            ]);
        }

        // Return Inertia page for regular web requests and Inertia requests
        return Inertia::render('NotificationPreferences', [
            'preferences' => $preferences,
            'available_types' => $availableTypes,
        ]);
    }

    /**
     * Update notification preferences
     */
    public function updatePreferences(Request $request)
    {
        Log::info('Notification preferences update request received', [
            'user_id' => Auth::id(),
            'request_data' => $request->all(),
            'is_ajax' => $request->ajax(),
        ]);

        $request->validate([
            'preferences' => 'required|array',
            'preferences.*.email_enabled' => 'nullable|boolean',
            'preferences.*.mobile_enabled' => 'nullable|boolean',
            'preferences.*.web_enabled' => 'nullable|boolean',
        ]);

        $userId = Auth::id();
        $level = Auth::user()->level();
        $preferences = $request->input('preferences');

        Log::info('Updating notification preferences', [
            'user_id' => $userId,
            'preferences' => $preferences,
        ]);

        try {
            foreach ($preferences as $type => $pref) {
                NotificationPreference::setPreferences($userId, $type, $pref, $level);
            }

            if ($request->ajax() || $request->wantsJson() || $request->header('Accept') === 'application/json') {
                return response()->json([
                    'success' => true,
                    'message' => 'Preferences updated successfully',
                ]);
            }

            return redirect()->back()->with('success', 'Preferences updated successfully');
        } catch (\Exception $e) {
            Log::error('Failed to update notification preferences', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            if ($request->ajax() || $request->wantsJson() || $request->header('Accept') === 'application/json') {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to update preferences',
                ], 500);
            }

            return redirect()->back()->with('error', 'Failed to update preferences');
        }
    }

    /**
     * Get notification types and their default settings
     */
    public function getTypes()
    {
        $level = Auth::user()->level();

        return response()->json([
            'success' => true,
            'types' => $level ? Notification::getAvailableTypes($level) : [],
            'priorities' => [
                Notification::PRIORITY_LOW,
                Notification::PRIORITY_NORMAL,
                Notification::PRIORITY_HIGH,
                Notification::PRIORITY_URGENT,
            ],
        ]);
    }

    /**
     * Create a test notification (for admin users)
     */
    public function createTest(Request $request)
    {
        if (! Auth::user()->isSuperAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized',
            ], 403);
        }

        $request->validate([
            'type' => 'required|string',
            'title' => 'required|string',
            'message' => 'required|string',
            'priority' => 'string|in:low,normal,high,urgent',
        ]);

        $notification = $this->notificationService->createAndSend(
            $request->input('type'),
            $request->input('title'),
            $request->input('message'),
            $request->input('data', []),
            [
                'priority' => $request->input('priority', 'normal'),
            ]
        );

        if ($notification) {
            return response()->json([
                'success' => true,
                'message' => 'Test notification created and sent',
                'notification_id' => $notification->id,
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Failed to create test notification',
        ], 500);
    }

    /**
     * Get notification statistics
     */
    public function getStats(Request $request)
    {
        $user = $request->user();
        $base = NotificationUser::forUser($user->id);
        $this->notificationService->applyRoleScopeToUserNotificationQuery($base, $user);

        $stats = [
            'total' => (clone $base)->count(),
            'unread' => (clone $base)->unread()->count(),
            'dismissed' => (clone $base)->dismissed()->count(),
            'by_type' => (clone $base)
                ->with('notification')
                ->get()
                ->groupBy('notification.type')
                ->map->count(),
            'by_priority' => (clone $base)
                ->with('notification')
                ->get()
                ->groupBy('notification.priority')
                ->map->count(),
        ];

        return response()->json([
            'success' => true,
            'stats' => $stats,
        ]);
    }

    /**
     * Current UI role for client-side org matching (web session + API token).
     *
     * @return array{roleable_type: string, roleable_id: string}|null
     */
    private function scopePayload(Request $request): ?array
    {
        $roleable = $request->user()->effectiveRoleable();
        if (! $roleable) {
            return null;
        }

        return [
            'roleable_type' => get_class($roleable),
            'roleable_id' => (string) $roleable->getKey(),
        ];
    }

    /**
     * Clean up old notifications
     */
    public function cleanup()
    {
        if (! Auth::user()->isSuperAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized',
            ], 403);
        }

        $daysOld = request()->input('days_old', 30);
        $deletedCount = $this->notificationService->cleanup($daysOld);

        return response()->json([
            'success' => true,
            'message' => "Cleaned up {$deletedCount} old notifications",
            'deleted_count' => $deletedCount,
        ]);
    }
}
