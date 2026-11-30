<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Wording of each outgoing email, edited from the screen instead of the code.
        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();      // quotation.sent, invoice.sent, dsr.daily
            $table->string('name');
            $table->string('subject');
            $table->text('body');                       // plain text with {placeholders}; blank lines become paragraphs
            $table->string('placeholders')->nullable(); // shown to the editor, e.g. "{customer} {number}"
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Every email the system tries to send, and what came of it.
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->string('template_key', 60)->nullable();
            $table->string('to_email');
            $table->string('to_name')->nullable();
            $table->string('subject');
            $table->nullableMorphs('related');
            $table->string('attachment_name')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_mime', 100)->nullable();
            $table->longText('body')->nullable();
            $table->enum('status', ['queued', 'sent', 'failed'])->default('queued');
            $table->text('error')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        // Customers who want the daily status report by email.
        Schema::table('customers', function (Blueprint $table) {
            $table->string('dsr_email')->nullable();
            $table->boolean('dsr_daily')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['dsr_email', 'dsr_daily']);
        });
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('notification_templates');
    }
};
