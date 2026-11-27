<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_runs', function (Blueprint $table) {
            $table->id();
            $table->string('item', 40)->index();
            $table->foreignId('user_id')->constrained();
            // The period being synced, fixed when the run is queued.
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            // queued, running, success, failed, test
            $table->string('status', 10)->index();
            $table->unsignedInteger('rows_inserted')->nullable();
            $table->unsignedInteger('rows_deleted')->nullable();
            $table->text('message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_runs');
    }
};
