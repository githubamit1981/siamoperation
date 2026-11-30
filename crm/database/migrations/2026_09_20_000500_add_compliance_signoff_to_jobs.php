<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who confirmed the job's compliance position, and when, before customs filing (F-CMP-06).
        Schema::table('jobs', function (Blueprint $table) {
            $table->timestamp('compliance_signed_off_at')->nullable();
            $table->foreignId('compliance_signed_off_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('compliance_signoff_note', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('compliance_signed_off_by');
            $table->dropColumn(['compliance_signed_off_at', 'compliance_signoff_note']);
        });
    }
};
