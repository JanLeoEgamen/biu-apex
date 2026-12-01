<?php

namespace App\Models;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// System-wide settings as key => value rows. Keys in use: `name`, `logo` (a path on the public disk) and
// `scheduled_syncs` and `test_mode` (1 / 0).
class Setting
{
    protected const TABLE = 'settings';

    private const CACHE_KEY = 'settings.all';

    // Cached: several things ask on every request. put() forgets it; the ten minutes only cover a row
    // written by hand or by another machine.
    public static function values(): array
    {
        return Cache::remember(self::CACHE_KEY, 600, fn () => self::fresh());
    }

    // Straight from the database, for a decision that must not be stale (test mode).
    public static function fresh(): array
    {
        return DB::table(self::TABLE)->pluck('value', 'key')->all();
    }

    public static function put(array $values): void
    {
        $now = now();

        DB::table(self::TABLE)->upsert(
            collect($values)->map(fn (?string $value, string $key) => [
                'key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now,
            ])->values()->all(),
            ['key'],
            ['value', 'updated_at'],
        );

        Cache::forget(self::CACHE_KEY);
    }
}
