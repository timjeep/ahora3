<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationUser extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'notification_user';

    protected $fillable = [
        'user_id',
        'notification_id',
        'read_at',
        'dismissed_at',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'dismissed_at' => 'datetime',
        ];
    }

    protected $appends = [
        'is_read',
        'is_dismissed',
    ];

    /**
     * Get the user that owns the notification
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the notification
     */
    public function notification(): BelongsTo
    {
        return $this->belongsTo(Notification::class);
    }

    /**
     * Mark notification as read
     */
    public function markAsRead(): void
    {
        if (! $this->read_at) {
            $this->update([
                'read_at' => now(),
            ]);
        }
    }

    /**
     * Mark notification as unread
     */
    public function markAsUnread(): void
    {
        if ($this->read_at) {
            $this->update([
                'read_at' => null,
            ]);
        }
    }

    /**
     * Dismiss notification
     */
    public function dismiss(): void
    {
        if (! $this->dismissed_at) {
            $this->update([
                'dismissed_at' => now(),
            ]);
        }
    }

    /**
     * Restore dismissed notification
     */
    public function restore(): void
    {
        if ($this->dismissed_at) {
            $this->update([
                'dismissed_at' => null,
            ]);
        }
    }

    /**
     * Scope for read notifications
     */
    public function scopeRead($query)
    {
        return $query->whereNotNull('read_at');
    }

    /**
     * Scope for unread notifications
     */
    public function scopeUnread($query)
    {
        return $query->whereNull('read_at');
    }

    /**
     * Scope for dismissed notifications
     */
    public function scopeDismissed($query)
    {
        return $query->whereNotNull('dismissed_at');
    }

    /**
     * Scope for active notifications (not dismissed)
     */
    public function scopeActive($query)
    {
        return $query->whereNull('dismissed_at');
    }

    /**
     * Scope for notifications by user
     */
    public function scopeForUser($query, string $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope for notifications by type
     */
    public function scopeOfType($query, string $type)
    {
        return $query->whereHas('notification', function ($q) use ($type) {
            $q->where('type', $type);
        });
    }

    /**
     * Scope for recent notifications
     */
    public function scopeRecent($query, int $days = 7)
    {
        return $query->where('created_at', '>=', now()->subDays($days));
    }

    /**
     * Check if notification is read (computed from read_at)
     */
    public function getIsReadAttribute(): bool
    {
        return $this->read_at !== null;
    }

    /**
     * Check if notification is dismissed (computed from dismissed_at)
     */
    public function getIsDismissedAttribute(): bool
    {
        return $this->dismissed_at !== null;
    }

    /**
     * Get notification age in human readable format
     */
    public function getAgeAttribute(): string
    {
        return $this->created_at->diffForHumans();
    }

    /**
     * Get time since read
     */
    public function getTimeSinceReadAttribute(): ?string
    {
        return $this->read_at ? $this->read_at->diffForHumans() : null;
    }

    /**
     * Get time since dismissed
     */
    public function getTimeSinceDismissedAttribute(): ?string
    {
        return $this->dismissed_at ? $this->dismissed_at->diffForHumans() : null;
    }
}
