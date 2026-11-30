<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phones running the company mobile app. Each row holds the push address and a hashed resume token that lets the app
 * start a new web session without the person typing their password again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('platform', ['android', 'ios']);
            $table->string('push_token', 255)->nullable();
            $table->string('device_name', 120);
            $table->string('app_version', 20);
            $table->char('resume_token_hash', 64)->nullable();
            $table->char('password_fingerprint', 64);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_devices');
    }
};
