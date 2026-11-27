<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** The permissions and the Super Admin role, as `php artisan db:seed` writes them. Safe to call twice. */
function seedPermissions(): void
{
    (new PermissionSeeder)->run();
}

/** Ids of permissions, by name. */
function permissionIds(string ...$names): array
{
    seedPermissions();

    return DB::table('permissions')->whereIn('name', $names)->pluck('id')->map(fn ($id) => (int) $id)->all();
}

/** A user holding exactly these permissions, granted to the account itself (no role needed). */
function userWith(string ...$permissions): User
{
    seedPermissions();

    return User::factory()->create()->givePermissionTo($permissions);
}

/** Create a role holding these permissions and return its id. */
function roleWith(string $name, string ...$permissions): int
{
    return Role::createRole(['name' => $name], permissionIds(...$permissions));
}

/** A user whose only access is one new role holding these permissions. */
function userInRole(string $roleName, string ...$permissions): User
{
    $user = User::factory()->create();
    User::syncUserRoles($user->id, [roleWith($roleName, ...$permissions)]);

    return $user->fresh();
}

function roleId(string $name): int
{
    return (int) DB::table('roles')->where('name', $name)->value('id');
}

function superAdmin(): User
{
    seedPermissions();

    return User::factory()->create()->assignRole(Role::SUPER_ADMIN);
}

/** The rows of a table feed (GET /users or /roles with the AJAX header), as the browser would get them. */
function feedRows(User $actor, string $url): array
{
    return test()->actingAs($actor)->getJson($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');
}

/** The feed row with this id, or null. */
function rowOf(array $rows, int $id): ?array
{
    return collect($rows)->firstWhere('id', $id);
}

/** A valid body for POST /users and PUT /users/{id}. */
function userPayload(array $roleIds, array $overrides = []): array
{
    return array_merge([
        'first_name' => 'New',
        'last_name' => 'Person',
        'email' => 'new@example.com',
        'password' => 'password-123',
        'password_confirmation' => 'password-123',
        'roles' => $roleIds,
    ], $overrides);
}
