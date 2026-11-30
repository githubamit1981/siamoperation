<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A job confirmed for a customer who was over their limit, overdue, or not KYC-verified: who allowed it and why.
        Schema::table('jobs', function (Blueprint $table) {
            $table->text('credit_override_reason')->nullable();
            $table->foreignId('credit_override_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('credit_override_at')->nullable();
        });

        // The date staff finished checking the customer's registration documents (PAN, GST, IEC). Empty means not yet.
        Schema::table('customers', function (Blueprint $table) {
            $table->date('kyc_verified_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('kyc_verified_on');
        });

        Schema::table('jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('credit_override_by');
            $table->dropColumn(['credit_override_reason', 'credit_override_at']);
        });
    }
};
