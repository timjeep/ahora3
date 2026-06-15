<?php

namespace App\Models\Concerns;

trait OrdersSiteEquipment
{
    abstract protected static function orderColumn(): string;

    public static function nextOrder(string $siteId, string $clientId): int
    {
        $order = static::query()
            ->where('site_id', $siteId)
            ->where('client_id', $clientId)
            ->orderByDesc(static::orderColumn())
            ->value(static::orderColumn());

        if ($order === null) {
            return 0;
        }

        return (int) $order + 1;
    }

    public function moveToOrder(int $newIndex): void
    {
        $column = static::orderColumn();
        $oldIndex = (int) $this->{$column};

        if ($oldIndex === $newIndex) {
            return;
        }

        if ($oldIndex < $newIndex) {
            static::query()
                ->where('site_id', $this->site_id)
                ->where('client_id', $this->client_id)
                ->whereBetween($column, [$oldIndex + 1, $newIndex])
                ->decrement($column);
        } else {
            static::query()
                ->where('site_id', $this->site_id)
                ->where('client_id', $this->client_id)
                ->whereBetween($column, [$newIndex, $oldIndex - 1])
                ->increment($column);
        }

        $this->{$column} = $newIndex;
        $this->save();
    }

    public function shiftOrdersDownAfterDelete(): void
    {
        $column = static::orderColumn();

        static::query()
            ->where('site_id', $this->site_id)
            ->where('client_id', $this->client_id)
            ->where($column, '>', $this->{$column})
            ->decrement($column);
    }
}
