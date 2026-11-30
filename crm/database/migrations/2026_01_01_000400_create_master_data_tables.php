<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Billing entity: Example International / Example Logistics Pvt Ltd (F-BIL-03 / F-BIL-03a).
        // Carries its own country, tax regime, currency and numbering series so an
        // overseas entity is later a new row + driver, not a re-architecture.
        Schema::create('billing_entities', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('short_code', 20)->unique();
            $table->string('legal_name')->nullable();
            $table->text('address')->nullable();
            $table->string('city', 120)->nullable();
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('country_state_id')->nullable()->constrained()->nullOnDelete();
            $table->string('pincode', 20)->nullable();
            $table->string('gstin', 20)->nullable();
            $table->string('pan', 20)->nullable();
            $table->string('cin', 30)->nullable();
            $table->string('iec', 20)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('letterhead_path')->nullable();
            $table->text('invoice_footer')->nullable();
            $table->foreignId('bank_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('base_currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            // Pluggable tax-regime driver key; IndiaGST is the only implementation in scope.
            $table->string('tax_regime', 40)->default('IndiaGST');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('financial_years', function (Blueprint $table) {
            $table->id();
            $table->string('label', 20)->unique();   // 2024-2025
            $table->string('short_label', 10);        // 24-25
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_current')->default(false);
            $table->boolean('is_closed')->default(false);
            $table->timestamps();
        });

        // Gapless per-entity per-FY sequences for jobs and invoices (F-SYS-03 / F-BIL-04).
        Schema::create('number_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 40);          // job, tax_invoice, quotation, lr ...
            $table->foreignId('billing_entity_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('financial_year_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('operation_type', 20)->nullable();
            $table->string('prefix', 30)->nullable();      // SL
            $table->string('segment', 30)->nullable();     // EXP / IMP
            $table->unsignedInteger('next_number')->default(1);
            $table->unsignedTinyInteger('padding')->default(0);
            // Tokens: {PREFIX} {SEGMENT} {FY} {SEQ}
            $table->string('format')->default('{PREFIX}/{SEGMENT}/{FY}/{SEQ}');
            $table->timestamps();
            $table->unique(
                ['document_type', 'billing_entity_id', 'financial_year_id', 'operation_type'],
                'number_sequences_unique'
            );
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('city', 120)->nullable();
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('country_state_id')->nullable()->constrained()->nullOnDelete();
            $table->string('pincode', 20)->nullable();
            $table->string('gstin', 20)->nullable();
            $table->string('pan', 20)->nullable();
            $table->string('iec', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->decimal('credit_limit', 18, 4)->default(0);
            $table->unsignedSmallInteger('credit_days')->default(0);
            $table->foreignId('preferred_billing_entity_id')->nullable()->constrained('billing_entities')->nullOnDelete();
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->enum('sanction_status', ['clear', 'restricted', 'blocked'])->default('clear');
            $table->text('sanction_note')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index('name');
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->morphs('contactable');
            $table->string('name');
            $table->string('designation', 120)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Schema::create('consignees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('city', 120)->nullable();
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->enum('sanction_status', ['clear', 'restricted', 'blocked'])->default('clear');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index('name');
        });

        // One vendor master with an is_transporter flag, per the client's own
        // "Vendor Master > Transporter Yes/No" blueprint - avoids duplicate records.
        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('city', 120)->nullable();
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('country_state_id')->nullable()->constrained()->nullOnDelete();
            $table->string('gstin', 20)->nullable();
            $table->string('pan', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->boolean('is_transporter')->default(false);
            $table->boolean('is_parking_vendor')->default(false);
            $table->boolean('is_cha')->default(false);
            $table->json('service_categories')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('bank_account', 40)->nullable();
            $table->string('bank_ifsc', 20)->nullable();
            $table->decimal('tds_percent', 6, 3)->default(0);
            $table->unsignedSmallInteger('payment_terms_days')->default(0);
            $table->enum('sanction_status', ['clear', 'restricted', 'blocked'])->default('clear');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['is_transporter', 'name']);
        });

        // Overseas agents / co-loaders - master + cost sheet reference only (D-4).
        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->text('address')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->boolean('is_coloader')->default(false);
            $table->json('services')->nullable();
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->text('commission_terms')->nullable();
            $table->enum('sanction_status', ['clear', 'restricted', 'blocked'])->default('clear');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('hsn_sac_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->enum('type', ['hsn', 'sac'])->default('hsn');
            $table->string('description');
            $table->decimal('cgst_percent', 6, 3)->default(0);
            $table->decimal('sgst_percent', 6, 3)->default(0);
            $table->decimal('igst_percent', 6, 3)->default(0);
            $table->decimal('rcm_percent', 6, 3)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('cargoes', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->foreignId('hsn_sac_code_id')->nullable()->constrained()->nullOnDelete();
            $table->string('default_packing_type', 60)->nullable();
            $table->boolean('is_hazardous')->default(false);
            $table->string('imdg_class', 20)->nullable();
            $table->string('iata_dgr_class', 20)->nullable();
            $table->boolean('is_dual_use')->default(false);
            // ITC-HS policy classification for restricted / prohibited screening (F-CMP-02).
            $table->enum('policy', ['free', 'restricted', 'prohibited', 'stc'])->default('free');
            $table->text('policy_note')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('vehicle_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('size', 30)->nullable();
            $table->decimal('weight_capacity_mt', 10, 3)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        // Vehicle registry - required for driver/vehicle document expiry warnings (F-VEH-05).
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('vehicle_no', 40)->unique();
            $table->foreignId('vehicle_type_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('owner_name')->nullable();
            $table->string('owner_pan', 20)->nullable();
            $table->string('rc_number', 40)->nullable();
            $table->date('rc_expiry')->nullable();
            $table->date('insurance_expiry')->nullable();
            $table->date('fitness_expiry')->nullable();
            $table->date('permit_expiry')->nullable();
            $table->date('puc_expiry')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index('vehicle_no');
        });

        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('mobile', 30)->nullable();
            $table->string('licence_no', 40)->nullable();
            $table->date('licence_expiry')->nullable();
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        // Charge heads carry their SAC code, per the client's Charge Master sheet.
        Schema::create('charge_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('code', 30)->nullable();
            $table->foreignId('hsn_sac_code_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('applies_to', ['both', 'revenue', 'cost'])->default('both');
            $table->enum('default_basis', ['per_vehicle', 'per_mt', 'per_package', 'lumpsum', 'percentage'])
                ->default('per_vehicle');
            $table->boolean('is_detention')->default(false);
            $table->boolean('is_parking')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('narrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('charge_head_id')->nullable()->constrained()->nullOnDelete();
            $table->string('text');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        // Project / order dimension - present across the client's DSR, Master Data,
        // Payment & Dues and planning sheets.
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 40)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('order_no', 60)->nullable();
            $table->date('order_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
        Schema::dropIfExists('narrations');
        Schema::dropIfExists('charge_heads');
        Schema::dropIfExists('drivers');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('vehicle_types');
        Schema::dropIfExists('cargoes');
        Schema::dropIfExists('hsn_sac_codes');
        Schema::dropIfExists('agents');
        Schema::dropIfExists('vendors');
        Schema::dropIfExists('consignees');
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('number_sequences');
        Schema::dropIfExists('financial_years');
        Schema::dropIfExists('billing_entities');
    }
};
