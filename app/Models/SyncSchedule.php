<?php

namespace App\Models;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// When each sync item runs by itself: at most one row per item.
class SyncSchedule
{
    protected const TABLE = 'sync_schedules';

    // Every schedule with the name of who set it, keyed by item.
    public static function getAll(): Collection
    {
        return DB::table(self::TABLE)
            ->join('users', 'users.id', '=', self::TABLE.'.user_id')
            ->select([self::TABLE.'.*', 'users.first_name', 'users.last_name', 'users.email'])
            ->get()
            ->keyBy('item');
    }

    // Create or replace an item's schedule. last_slot is left alone: saving the same time again must
    // not run it a second time.
    public static function saveFor(string $item, bool $enabled, array $days, string $time, int $userId): void
    {
        sort($days);
        $now = now();

        DB::table(self::TABLE)->upsert(
            [[
                'item' => $item,
                'enabled' => $enabled,
                'days' => implode(',', $days),
                'time' => $time,
                'user_id' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['item'],
            ['enabled', 'days', 'time', 'user_id', 'updated_at'],
        );
    }

    // Switch off everything this user set (a restored account must not restart its old schedules).
    public static function disableFor(int $userId): void
    {
        DB::table(self::TABLE)->where('user_id', $userId)->update(['enabled' => false, 'updated_at' => now()]);
    }

    // Take this slot. False when it was already taken, so two schedulers cannot both run it.
    public static function claim(int $scheduleId, string $slot): bool
    {
        return DB::table(self::TABLE)
            ->where('id', $scheduleId)
            ->where(fn ($query) => $query->whereNull('last_slot')->orWhere('last_slot', '!=', $slot))
            ->update(['last_slot' => $slot]) === 1;
    }
}
