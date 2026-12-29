<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class NotificationPreference extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $table = 'notification_preferences';

    protected $fillable = [
        'user_id',
        'level',
        'notification_type',
        'email_enabled',
        'mobile_enabled',
        'web_enabled',
    ];

    protected function casts(): array
    {
        return [
            'email_enabled' => 'boolean',
            'mobile_enabled' => 'boolean',
            'web_enabled' => 'boolean',
        ];
    }

    public static function getPreferences(string $userId, string $type, ?string $level): ?self
    {
        return static::query()
            ->where('user_id', $userId)
            ->where('notification_type', $type)
            ->when(
                $level,
                fn ($query) => $query->where('level', $level),
                fn ($query) => $query->whereNull('level'),
            )
            ->first();
    }

    /**
     * @return array<string, array{email_enabled: bool, mobile_enabled: bool, web_enabled: bool, enabled: bool}>
     */
    public static function getUserPreferences(string $userId, ?string $level): array
    {
        return static::query()
            ->where('user_id', $userId)
            ->when(
                $level,
                fn ($query) => $query->where('level', $level),
                fn ($query) => $query->whereNull('level'),
            )
            ->get()
            ->mapWithKeys(fn (self $preference): array => [
                $preference->notification_type => [
                    'email_enabled' => $preference->email_enabled,
                    'mobile_enabled' => $preference->mobile_enabled,
                    'web_enabled' => $preference->web_enabled,
                    'enabled' => $preference->web_enabled,
                ],
            ])
            ->all();
    }

    /**
     * @return array{email_enabled: bool, mobile_enabled: bool, web_enabled: bool, enabled: bool}
     */
    public static function getDefaultPreferences(string $type): array
    {
        return [
            'email_enabled' => false,
            'mobile_enabled' => false,
            'web_enabled' => true,
            'enabled' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $preferences
     */
    public static function setPreferences(string $userId, string $type, array $preferences, ?string $level): void
    {
        $enabled = array_key_exists('enabled', $preferences)
            ? (bool) $preferences['enabled']
            : (bool) ($preferences['web_enabled'] ?? true);

        static::query()->updateOrCreate(
            [
                'user_id' => $userId,
                'level' => $level,
                'notification_type' => $type,
            ],
            [
                'email_enabled' => (bool) ($preferences['email_enabled'] ?? false),
                'mobile_enabled' => (bool) ($preferences['mobile_enabled'] ?? false),
                'web_enabled' => $enabled,
            ],
        );
    }

    public function wantsNotification(string $type): bool
    {
        return $this->web_enabled || $this->email_enabled || $this->mobile_enabled;
    }

    /**
     * @return list<string>
     */
    public function getEnabledChannels(): array
    {
        $channels = [];

        if ($this->web_enabled) {
            $channels[] = 'web';
        }

        if ($this->email_enabled) {
            $channels[] = 'email';
        }

        if ($this->mobile_enabled) {
            $channels[] = 'mobile';
        }

        return $channels;
    }
}
