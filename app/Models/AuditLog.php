<?php

namespace App\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// The audit trail. Append only: nothing in the app updates or deletes a row.
class AuditLog
{
    protected const TABLE = 'audit_logs';

    // The table feed pages, sorts and searches in SQL, because this table only grows.
    public static function feed(): Builder
    {
        return DB::table(self::TABLE);
    }

    // $actor defaults to the signed-in user. A failed write is reported and never blocks what the
    // person was doing (it has already happened).
    public static function record(string $action, ?string $subject = null, array $changes = [], ?Authenticatable $actor = null): void
    {
        rescue(function () use ($action, $subject, $changes, $actor) {
            $actor ??= auth()->user();

            DB::table(self::TABLE)->insert([
                'user_id' => $actor?->getAuthIdentifier(),
                'actor' => $actor ? ($actor->name === $actor->email ? $actor->email : "{$actor->name} ({$actor->email})") : null,
                'action' => $action,
                'subject' => $subject === null ? null : Str::limit($subject, 2000),
                'changes' => $changes ? json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null,
                'ip' => request()->ip(),
                'created_at' => now(),
            ]);
        });
    }

    // What differs between two snapshots: [old, new] per field, ['added', 'removed'] for a list.
    public static function diff(array $before, array $after): array
    {
        $changes = [];

        foreach (array_keys($before + $after) as $field) {
            $old = $before[$field] ?? null;
            $new = $after[$field] ?? null;

            if (is_array($old) || is_array($new)) {
                $added = array_values(array_diff((array) $new, (array) $old));
                $removed = array_values(array_diff((array) $old, (array) $new));

                if ($added || $removed) {
                    $changes[$field] = ['added' => $added, 'removed' => $removed];
                }
            } elseif ((string) $old !== (string) $new) {
                $changes[$field] = [$old, $new];
            }
        }

        return $changes;
    }
}
