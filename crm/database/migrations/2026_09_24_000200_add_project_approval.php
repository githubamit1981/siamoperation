<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Projects sits in the same "Parties" group as Customers, Vendors, Consignees and Agents, and is now
 * brought under the same approval rule as the other four (2026_09_24_000100_add_party_approvals.php) -
 * see that migration's comment for the full explanation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $blueprint) {
            $blueprint->string('approval_status', 20)->default('pending')->after('is_active');
            $blueprint->foreignId('approved_by')->nullable()->after('approval_status')->constrained('users')->nullOnDelete();
            $blueprint->timestamp('approved_at')->nullable()->after('approved_by');
            $blueprint->text('rejection_reason')->nullable()->after('approved_at');
        });

        DB::table('projects')->update(['approval_status' => 'approved']);
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $blueprint) {
            $blueprint->dropConstrainedForeignId('approved_by');
            $blueprint->dropColumn(['approval_status', 'approved_at', 'rejection_reason']);
        });
    }
};
