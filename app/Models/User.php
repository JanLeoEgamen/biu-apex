<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Traits\HasRoles;

// Eloquent stays here because Laravel's login and Spatie's permission checks need it (and
// SoftDeletes keeps a deleted user from signing in). The Users page reads and writes through the
// static query-builder methods below, like the other CRUD models.
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected const TABLE = 'users';

    protected const PIVOT = 'model_has_roles';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    // The full name is derived, never stored.
    public static function fullName(string $firstName, string $lastName): string
    {
        return trim($firstName.' '.$lastName);
    }

    // $user->name, for display (top bar, mail). An invited user has no name yet, so the email stands in.
    protected function name(): Attribute
    {
        return Attribute::get(fn () => self::fullName((string) $this->first_name, (string) $this->last_name) ?: (string) $this->email);
    }

    /* -------- Reads -------- */

    // Every live user with their role names, for the table feed (the browser pages, sorts and searches it).
    public static function getAll(): Collection
    {
        $roles = self::rolesByUser();

        return DB::table(self::TABLE)
            ->whereNull('deleted_at')
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->orderBy('id')
            ->get(['id', 'first_name', 'last_name', 'email'])
            ->map(function (object $user) use ($roles) {
                $name = self::fullName($user->first_name, $user->last_name);
                // No name yet: invited, and has not signed in with Google or filled in the profile.
                $user->invited = $name === '';
                $user->name = $name ?: $user->email;
                $user->role_names = $roles[$user->id] ?? [];

                return $user;
            });
    }

    // One live user with their role ids (the edit modal ticks them). The row is sent to the browser as
    // it is, so the columns are listed: never the password hash or remember_token.
    public static function findById(int $userId): ?object
    {
        $user = DB::table(self::TABLE)
            ->where('id', $userId)
            ->whereNull('deleted_at')
            ->first(['id', 'first_name', 'last_name', 'email']);

        if (! $user) {
            return null;
        }

        $user->roles = self::roleIdsOfUser($userId);

        return $user;
    }

    // Check whether a live user exists (before updating or deleting one).
    public static function existsById(int $userId): bool
    {
        return DB::table(self::TABLE)->where('id', $userId)->whereNull('deleted_at')->exists();
    }

    // Whether the user holds the Super Admin role. Such an account is never deleted
    // (UserController::destroy, ProfileController::destroy and deleteUser() all ask).
    public static function isSuperAdmin(int $userId): bool
    {
        return DB::table(self::PIVOT)
            ->join('roles', 'roles.id', '=', self::PIVOT.'.role_id')
            ->where(self::PIVOT.'.model_type', self::class)
            ->where(self::PIVOT.'.model_id', $userId)
            ->where('roles.name', Role::SUPER_ADMIN)
            ->exists();
    }

    // Role names of every user, keyed by user id: the feed needs them in one query.
    public static function rolesByUser(): Collection
    {
        return DB::table(self::PIVOT)
            ->join('roles', 'roles.id', '=', self::PIVOT.'.role_id')
            ->where(self::PIVOT.'.model_type', self::class)
            ->orderBy('roles.name')
            ->get([self::PIVOT.'.model_id', 'roles.name'])
            ->groupBy('model_id')
            ->map(fn (Collection $rows) => $rows->pluck('name')->all());
    }

    // Role ids of every user, and the permissions given to an account itself (outside any role), both
    // keyed by user id: AccessGuard asks them for each row of the users list.
    public static function roleIdMap(): array
    {
        return DB::table(self::PIVOT)
            ->where('model_type', self::class)
            ->get(['model_id', 'role_id'])
            ->groupBy('model_id')
            ->map(fn (Collection $rows) => $rows->map(fn (object $row) => (int) $row->role_id)->all())
            ->all();
    }

    public static function directPermissionMap(): array
    {
        return DB::table('model_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'model_has_permissions.permission_id')
            ->where('model_has_permissions.model_type', self::class)
            ->get(['model_has_permissions.model_id', 'permissions.name'])
            ->groupBy('model_id')
            ->map(fn (Collection $rows) => $rows->pluck('name')->all())
            ->all();
    }

    public static function roleIdsOfUser(int $userId): array
    {
        return DB::table(self::PIVOT)
            ->where('model_type', self::class)
            ->where('model_id', $userId)
            ->pluck('role_id')
            ->map(fn ($roleId) => (int) $roleId)
            ->all();
    }

    // What the audit log compares before and after a change. Never the password.
    public static function auditSnapshot(int $userId): array
    {
        $user = DB::table(self::TABLE)->where('id', $userId)->first(['first_name', 'last_name', 'email']);

        return (array) $user + ['roles' => self::rolesByUser()->get($userId, [])];
    }

    /* -------- Writes -------- */

    // Create a user and return their id. The query builder does not go through the model's casts,
    // so the password is hashed here. An invitation has no name or password: the name stays blank and
    // the password is a random one nobody knows. A deleted account's email brings that account back.
    public static function createUser(array $attributes, array $roleIds): int
    {
        $now = now();
        $values = [
            'first_name' => $attributes['first_name'] ?? '',
            'last_name' => $attributes['last_name'] ?? '',
            'password' => Hash::make($attributes['password'] ?? Str::random(40)),
            'updated_at' => $now,
        ];

        return DB::transaction(function () use ($attributes, $roleIds, $values, $now) {
            $userId = (int) DB::table(self::TABLE)->where('email', $attributes['email'])->whereNotNull('deleted_at')->value('id');

            if ($userId) {
                self::restoreUser($userId, $values);
            } else {
                $userId = (int) DB::table(self::TABLE)->insertGetId($values + ['email' => $attributes['email'], 'created_at' => $now]);
            }

            self::syncUserRoles($userId, $roleIds);

            return $userId;
        });
    }

    // Bring a deleted account back under its old id (its run history stays), as a fresh invitation:
    // nothing that could sign in or act as it before the deletion survives.
    private static function restoreUser(int $userId, array $values): void
    {
        $email = DB::table(self::TABLE)->where('id', $userId)->value('email');

        DB::table(config('session.table'))->where('user_id', $userId)->delete();
        DB::table(config('auth.passwords.users.table'))->where('email', $email)->delete();
        DB::table('model_has_permissions')->where('model_type', self::class)->where('model_id', $userId)->delete();
        SyncSchedule::disableFor($userId);

        DB::table(self::TABLE)->where('id', $userId)->update($values + [
            'deleted_at' => null,
            'email_verified_at' => null,
            'remember_token' => null,
        ]);
    }

    // Update a user and replace their roles. A blank password keeps the stored one.
    public static function updateUser(int $userId, array $attributes, array $roleIds): int
    {
        $values = [
            'first_name' => (string) ($attributes['first_name'] ?? ''),
            'last_name' => (string) ($attributes['last_name'] ?? ''),
            'email' => $attributes['email'],
            'updated_at' => now(),
        ];

        if (! empty($attributes['password'])) {
            $values['password'] = Hash::make($attributes['password']);
        }

        $changed = DB::table(self::TABLE)->where('id', $userId)->whereNull('deleted_at')->update($values);

        self::syncUserRoles($userId, $roleIds);

        return $changed;
    }

    // Soft delete a user and drop their roles (a deleted account has no access on purpose).
    public static function deleteUser(int $userId): bool
    {
        // Last line of defence: whatever calls this, a Super Admin stays.
        if (self::isSuperAdmin($userId)) {
            return false;
        }

        $now = now();

        $deleted = DB::table(self::TABLE)
            ->where('id', $userId)
            ->whereNull('deleted_at')
            ->update(['deleted_at' => $now, 'updated_at' => $now]) === 1;

        if ($deleted) {
            self::syncUserRoles($userId, []);
        }

        return $deleted;
    }

    // Replace a user's roles: delete that user's rows, insert the posted ids.
    public static function syncUserRoles(int $userId, array $roleIds): void
    {
        DB::table(self::PIVOT)
            ->where('model_type', self::class)
            ->where('model_id', $userId)
            ->delete();

        $rows = collect($roleIds)
            ->map(fn ($roleId) => (int) $roleId)
            ->unique()
            ->map(fn (int $roleId) => [
                'role_id' => $roleId,
                'model_type' => self::class,
                'model_id' => $userId,
            ])
            ->values()
            ->all();

        if ($rows) {
            DB::table(self::PIVOT)->insert($rows);
        }

        // The package keeps a permission map in its cache; a write behind its back has to drop it.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
