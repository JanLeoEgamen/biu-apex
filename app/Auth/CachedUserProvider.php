<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

// Eloquent's provider, except that the user a session points to comes from the cache, with the roles
// and direct permissions the `permission:` middleware is about to ask for: three database round trips
// less on every request. watch() sees every write to the tables below, from any process on this
// machine, and changes the epoch that is part of every cache key. The TTL only bounds what it cannot
// see (a row edited by hand, or written by another machine).
class CachedUserProvider extends EloquentUserProvider
{
    private const TABLES = 'users|roles|permissions|model_has_roles|model_has_permissions|role_has_permissions';

    private const EPOCH = 'auth.epoch';

    // A write not yet versioned; and one versioned, to be versioned again once it is final.
    private static bool $dirty = false;

    private static bool $unsettled = false;

    public function retrieveById($identifier)
    {
        $ttl = (int) config('auth.cache_ttl');

        if ($ttl <= 0) {
            return parent::retrieveById($identifier);
        }

        self::flush();

        return Cache::remember(
            'auth.user.'.Cache::get(self::EPOCH, '0').'.'.$identifier,
            $ttl,
            fn () => parent::retrieveById($identifier)?->load(['roles', 'permissions']),
        );
    }

    // Called once at boot.
    public static function watch(): void
    {
        // Only notes the write: a cache write here would run inside the caller's statement.
        DB::listen(function ($query) {
            if (preg_match('/^\s*(?:insert\s+(?:ignore\s+)?into|update|delete\s+from|truncate(?:\s+table)?)\s+[`"]?(?:'.self::TABLES.')\b/i', $query->sql)) {
                self::$dirty = true;
            }
        });

        // A reader between a write and its commit may have cached the old rows: version once more.
        Event::listen([TransactionCommitted::class, JobProcessed::class], fn () => self::settle());
        app()->terminating(fn () => self::settle());
        // migrate:fresh empties the tables without a statement the listener understands.
        Event::listen(MigrationsEnded::class, function () {
            self::$dirty = true;
            self::settle();
        });
    }

    private static function flush(): void
    {
        if (self::$dirty) {
            self::$dirty = false;
            self::$unsettled = true;
            self::bump();
        }
    }

    private static function settle(): void
    {
        self::flush();

        if (self::$unsettled) {
            self::$unsettled = false;
            self::bump();
        }
    }

    private static function bump(): void
    {
        // The cache must never break the code that wrote the row (no cache table mid migration).
        rescue(fn () => Cache::forever(self::EPOCH, (string) Str::uuid()), report: false);
    }
}
