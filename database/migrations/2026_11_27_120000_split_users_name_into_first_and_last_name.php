<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// users.name held two facts in one column. Every row (deleted accounts too) is split before the
// old column is dropped.
return new class extends Migration
{
    public function up(): void
    {
        // MySQL fills the existing rows of a new NOT NULL string column with ''.
        Schema::table('users', function (Blueprint $table) {
            $table->string('first_name')->after('id');
            $table->string('last_name')->after('first_name');
        });

        foreach (DB::table('users')->get(['id', 'name']) as $user) {
            [$first, $last] = $this->split($user->name);

            DB::table('users')->where('id', $user->id)->update(['first_name' => $first, 'last_name' => $last]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('name');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->after('id');
        });

        DB::table('users')->update(['name' => DB::raw("TRIM(CONCAT(first_name, ' ', last_name))")]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['first_name', 'last_name']);
        });
    }

    // The last word is the last name, the rest the first name ("Jan Leo Egamen" = "Jan Leo" +
    // "Egamen"). A one-word name has an empty last name. A two-word surname ("Dela Cruz") cannot be
    // told apart and has to be corrected by hand on the Users page.
    public function split(string $name): array
    {
        $words = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
        $last = count($words) > 1 ? array_pop($words) : '';

        return [implode(' ', $words), $last];
    }
};
