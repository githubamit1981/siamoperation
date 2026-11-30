<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Only an admin (masters_parties.approve) may finalise a Customer, Vendor, Consignee or Agent - anyone else
 * with edit rights can still add or change one, but it stays "pending" and cannot be picked anywhere else
 * (job, quotation, invoice, LR, ...) until approved. This is enforced through the existing `is_active` flag
 * that every one of those pickers already filters on: a record can never be active while not approved.
 *
 * Existing rows are records the business already deals with, not new/unvetted entries, so they are
 * approved outright and keep whatever `is_active` value they already had.
 */
return new class extends Migration
{
    private const TABLES = ['customers', 'vendors', 'consignees', 'agents'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->string('approval_status', 20)->default('pending')->after('is_active');
                $blueprint->foreignId('approved_by')->nullable()->after('approval_status')->constrained('users')->nullOnDelete();
                $blueprint->timestamp('approved_at')->nullable()->after('approved_by');
                $blueprint->text('rejection_reason')->nullable()->after('approved_at');
            });

            DB::table($table)->update(['approval_status' => 'approved']);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropConstrainedForeignId('approved_by');
                $blueprint->dropColumn(['approval_status', 'approved_at', 'rejection_reason']);
            });
        }
    }
};
