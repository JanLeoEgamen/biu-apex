<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;

// System-wide settings as key => value rows. Keys in use: `name`, `logo` (a path on the public disk) and
// `scheduled_syncs` and `test_mode` (1 / 0).
class Setting
{
    protected const TABLE = 'settings';

    public static function values(): array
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
    }
}
