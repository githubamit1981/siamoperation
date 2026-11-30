<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The Letter of Undertaking (LUT) under which exports are invoiced without IGST, valid for one financial year at a time.
        Schema::table('billing_entities', function (Blueprint $table) {
            $table->string('lut_no', 60)->nullable()->after('iec');
            $table->date('lut_valid_from')->nullable()->after('lut_no');
            $table->date('lut_valid_to')->nullable()->after('lut_valid_from');
        });

        // The LUT quoted on the invoice, and the e-invoice reference the invoice portal returned for it.
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('lut_no', 60)->nullable()->after('is_lut');
            $table->string('irn', 64)->nullable()->after('remarks');
            $table->string('irn_ack_no', 30)->nullable()->after('irn');
            $table->date('irn_ack_on')->nullable()->after('irn_ack_no');
            $table->index('irn');
        });

        // Customs duty rates by HS code, for estimating the duty on an import before the bill of entry is assessed.
        Schema::create('duty_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hsn_sac_code_id')->constrained('hsn_sac_codes')->cascadeOnDelete();
            $table->decimal('bcd_percent', 8, 3)->default(0);      // basic customs duty, on the assessable value
            $table->decimal('sws_percent', 8, 3)->default(10);     // social welfare surcharge, a percentage of the BCD
            $table->decimal('cess_percent', 8, 3)->default(0);     // any other duty or cess on the assessable value (AIDC, anti-dumping as a rate)
            $table->decimal('igst_percent', 8, 3)->default(18);    // integrated tax, on assessable value + duties
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('notes', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['hsn_sac_code_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('duty_rates');

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['irn']);
            $table->dropColumn(['lut_no', 'irn', 'irn_ack_no', 'irn_ack_on']);
        });

        Schema::table('billing_entities', function (Blueprint $table) {
            $table->dropColumn(['lut_no', 'lut_valid_from', 'lut_valid_to']);
        });
    }
};
