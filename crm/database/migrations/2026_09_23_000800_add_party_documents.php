<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a KYC-style document (PAN, GST certificate, cancelled cheque, agreement, ...) be uploaded against a
 * Customer or Vendor record, not only against a job. The existing `documents` table already supports any
 * record (it is polymorphic); this only adds a `for_jobs` / `for_parties` scope to Document Types, so the
 * same master decides what is offered on each of the two upload forms, and seeds a starter set for parties.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_types', function (Blueprint $table) {
            $table->boolean('for_jobs')->default(true)->after('applies_domestic');
            $table->boolean('for_parties')->default(false)->after('for_jobs');
        });

        $now = now();

        foreach ([
            ['name' => 'PAN Card', 'category' => 'KYC', 'has_expiry' => false],
            ['name' => 'GST Certificate', 'category' => 'KYC', 'has_expiry' => false],
            ['name' => 'IEC Certificate', 'category' => 'KYC', 'has_expiry' => false],
            ['name' => 'Cancelled Cheque / Bank Proof', 'category' => 'KYC', 'has_expiry' => false],
            ['name' => 'Company Registration / Incorporation Certificate', 'category' => 'KYC', 'has_expiry' => false],
            ['name' => 'Rate Agreement / Contract', 'category' => 'Agreement', 'has_expiry' => true],
            ['name' => 'Other', 'category' => 'Other', 'has_expiry' => false],
        ] as $type) {
            DB::table('document_types')->updateOrInsert(
                ['name' => $type['name']],
                [
                    'category' => $type['category'], 'has_expiry' => $type['has_expiry'],
                    'is_generatable' => false, 'required_for_billing' => false,
                    'applies_export' => false, 'applies_import' => false, 'applies_domestic' => false,
                    'for_jobs' => false, 'for_parties' => true, 'is_active' => true,
                    'created_at' => $now, 'updated_at' => $now,
                ]
            );
        }
    }

    public function down(): void
    {
        DB::table('document_types')->where('for_parties', true)->where('for_jobs', false)->delete();

        Schema::table('document_types', function (Blueprint $table) {
            $table->dropColumn(['for_jobs', 'for_parties']);
        });
    }
};
