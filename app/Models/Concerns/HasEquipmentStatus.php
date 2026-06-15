<?php

namespace App\Models\Concerns;

trait HasEquipmentStatus
{
    public const STATUS_INACTIVE = 1;

    public const STATUS_ACTIVE = 2;

    public const STATUS_TECHADD = 3;

    public const STATUS_NOTPRESENT = 4;

    /**
     * @return array<int, string>
     */
    protected static function statusStrings(): array
    {
        return [
            self::STATUS_INACTIVE => 'Inactive',
            self::STATUS_ACTIVE => 'Active',
            self::STATUS_TECHADD => 'Tech Added',
        ];
    }

    public function statusLabel(): string
    {
        return static::statusStrings()[$this->status] ?? 'Unknown';
    }

    /**
     * @return list<int>
     */
    public static function validStatusKeys(): array
    {
        return array_keys(static::statusStrings());
    }
}
