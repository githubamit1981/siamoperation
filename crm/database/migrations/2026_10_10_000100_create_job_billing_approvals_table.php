<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin approval to bill a job whose cost sheet margin is negative. One row per request or decision, so the history is
 * kept. An approval covers the job's tax invoices for as long as the loss does not grow beyond the margin approved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_billing_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10); // requested, approved, rejected
            $table->decimal('margin_inr', 18, 4);
            $table->decimal('margin_percent', 10, 4)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('request_note', 500)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
            $table->index(['job_id', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_billing_approvals');
    }
};
