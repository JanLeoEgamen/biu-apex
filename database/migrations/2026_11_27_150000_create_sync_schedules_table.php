<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('item', 40)->unique();
            // ISO weekdays, 1 = Monday, comma separated.
            $table->string('days', 20);
            $table->string('time', 5);
            $table->boolean('enabled')->default(false);
            // Who set it: scheduled runs are theirs, and need their permission when they fire.
            $table->foreignId('user_id')->constrained();
            // The last "Y-m-d H:i" it fired for, so one slot never runs twice.
            $table->string('last_slot', 16)->nullable();
            $table->timestamps();
        });

        Schema::table('sync_runs', function (Blueprint $table) {
            $table->boolean('scheduled')->default(false)->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('sync_runs', function (Blueprint $table) {
            $table->dropColumn('scheduled');
        });

        Schema::dropIfExists('sync_schedules');
    }
};
