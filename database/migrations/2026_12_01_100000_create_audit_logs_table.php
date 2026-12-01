<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Who did what, and when. No foreign key and the person's name is copied in: an entry must
    // outlive the account and the record it is about.
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            // Null for a failed sign-in.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('actor', 600)->nullable();
            $table->string('action', 80);
            $table->text('subject')->nullable();
            $table->json('changes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
