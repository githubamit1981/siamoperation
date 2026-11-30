<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_templates', function (Blueprint $table) {
            // Who the email is for, what record it is about, when it goes out, and whether the system may send it on its own.
            $table->string('audience', 20)->default('customer')->after('name');
            $table->string('context', 30)->nullable()->after('audience');
            $table->boolean('auto_send')->default(false)->after('is_active');
            $table->string('trigger', 255)->nullable()->after('auto_send');
        });

        // A message that was not sent because nobody could be addressed is worth a line in the log.
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->enum('status', ['queued', 'sent', 'failed', 'skipped'])->default('queued')->change();
            $table->string('to_email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->enum('status', ['queued', 'sent', 'failed'])->default('queued')->change();
            $table->string('to_email')->nullable(false)->change();
        });

        Schema::table('notification_templates', function (Blueprint $table) {
            $table->dropColumn(['audience', 'context', 'auto_send', 'trigger']);
        });
    }
};
