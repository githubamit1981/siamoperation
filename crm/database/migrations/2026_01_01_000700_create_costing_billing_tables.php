<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per vehicle, holding BOTH sides of the detention calculation:
        // what is payable to the transporter and what is billable to the customer.
        Schema::create('detention_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_vehicle_id')->constrained()->cascadeOnDelete();

            // Clock runs from the detention-start milestone to the detention-end
            // milestone as configured on the template. For the India->Bangladesh
            // road lane that is Kalitala entry -> unloading, inclusive of both days.
            $table->date('clock_start_date')->nullable();
            $table->date('clock_end_date')->nullable();
            $table->string('clock_start_code', 40)->nullable();
            $table->string('clock_end_code', 40)->nullable();
            $table->unsignedSmallInteger('total_days')->default(0);

            $table->foreignId('payable_rule_id')->nullable()->constrained('detention_rules')->nullOnDelete();
            $table->unsignedSmallInteger('payable_free_days')->default(0);
            $table->unsignedSmallInteger('payable_chargeable_days')->default(0);
            $table->unsignedSmallInteger('payable_slab1_days')->default(0);
            $table->decimal('payable_slab1_rate', 18, 4)->default(0);
            $table->decimal('payable_slab1_amount', 18, 4)->default(0);
            $table->unsignedSmallInteger('payable_slab2_days')->default(0);
            $table->decimal('payable_slab2_rate', 18, 4)->default(0);
            $table->decimal('payable_slab2_amount', 18, 4)->default(0);
            $table->decimal('payable_total', 18, 4)->default(0);

            $table->foreignId('billable_rule_id')->nullable()->constrained('detention_rules')->nullOnDelete();
            $table->unsignedSmallInteger('billable_free_days')->default(0);
            $table->unsignedSmallInteger('billable_chargeable_days')->default(0);
            $table->unsignedSmallInteger('billable_slab1_days')->default(0);
            $table->decimal('billable_slab1_rate', 18, 4)->default(0);
            $table->decimal('billable_slab1_amount', 18, 4)->default(0);
            $table->unsignedSmallInteger('billable_slab2_days')->default(0);
            $table->decimal('billable_slab2_rate', 18, 4)->default(0);
            $table->decimal('billable_slab2_amount', 18, 4)->default(0);
            $table->decimal('billable_total', 18, 4)->default(0);

            $table->decimal('detention_margin', 18, 4)->default(0);
            $table->decimal('detention_margin_percent', 9, 4)->default(0);

            $table->boolean('is_overridden')->default(false);
            $table->text('override_reason')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('calculated_at')->nullable();
            $table->timestamps();
            $table->unique('job_vehicle_id');
            $table->index('job_id');
        });

        Schema::create('vendor_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_id')->nullable()->constrained()->nullOnDelete();
            $table->string('bill_no', 60);
            $table->date('bill_date');
            $table->date('due_date')->nullable();
            $table->decimal('basic_amount', 18, 4)->default(0);
            $table->decimal('cgst_amount', 18, 4)->default(0);
            $table->decimal('sgst_amount', 18, 4)->default(0);
            $table->decimal('igst_amount', 18, 4)->default(0);
            $table->decimal('tds_amount', 18, 4)->default(0);
            $table->decimal('debit_note_amount', 18, 4)->default(0);
            $table->decimal('total_amount', 18, 4)->default(0);
            $table->decimal('payable_amount', 18, 4)->default(0);
            $table->decimal('paid_amount', 18, 4)->default(0);
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->decimal('exchange_rate', 18, 6)->default(1);
            $table->string('attachment_path')->nullable();
            $table->enum('status', ['draft', 'submitted', 'approved', 'part_paid', 'paid', 'rejected'])->default('draft');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['vendor_id', 'bill_no']);
            $table->index('status');
        });

        Schema::create('expense_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('charge_head_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('vendor_bill_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('narration_id')->nullable()->constrained()->nullOnDelete();
            $table->string('narration_text')->nullable();
            $table->string('basis', 30)->default('per_vehicle');
            $table->decimal('quantity', 18, 4)->default(1);
            $table->decimal('rate', 18, 4)->default(0);
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->decimal('exchange_rate', 18, 6)->default(1);
            $table->decimal('basic_amount', 18, 4)->default(0);
            $table->decimal('cgst_percent', 6, 3)->default(0);
            $table->decimal('cgst_amount', 18, 4)->default(0);
            $table->decimal('sgst_percent', 6, 3)->default(0);
            $table->decimal('sgst_amount', 18, 4)->default(0);
            $table->decimal('igst_percent', 6, 3)->default(0);
            $table->decimal('igst_amount', 18, 4)->default(0);
            $table->boolean('is_rcm')->default(false);
            $table->decimal('rcm_percent', 6, 3)->default(0);
            $table->decimal('total_amount', 18, 4)->default(0);
            $table->decimal('total_amount_inr', 18, 4)->default(0);
            $table->boolean('is_provisional')->default(false);
            $table->enum('status', ['draft', 'submitted', 'approved', 'rejected'])->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['job_id', 'status']);
        });

        Schema::create('cost_sheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained()->cascadeOnDelete();
            $table->string('ref_no', 60)->nullable();
            $table->unsignedSmallInteger('revision')->default(1);
            $table->string('origin')->nullable();
            $table->string('destination')->nullable();
            $table->string('shipper')->nullable();
            $table->string('consignee')->nullable();
            $table->decimal('exchange_rate', 18, 6)->default(1);
            $table->decimal('gross_weight_mt', 14, 4)->nullable();
            $table->decimal('volume', 14, 4)->nullable();
            $table->unsignedInteger('no_of_packages')->nullable();
            $table->enum('default_payment_terms', ['prepaid', 'collect'])->default('prepaid');
            $table->decimal('revenue_total_inr', 18, 4)->default(0);
            $table->decimal('cost_total_inr', 18, 4)->default(0);
            $table->decimal('grand_total_inr', 18, 4)->default(0);
            $table->decimal('margin_percent', 9, 4)->default(0);
            $table->enum('status', ['draft', 'approved', 'locked'])->default('draft');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['job_id', 'revision']);
        });

        // Each line keeps sale and cost side by side, split prepaid/collect and
        // carrying both the transaction currency amount and its INR equivalent.
        Schema::create('cost_sheet_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cost_sheet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('charge_head_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->string('basis', 30)->default('per_vehicle');
            $table->decimal('quantity', 18, 4)->default(1);
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->decimal('exchange_rate', 18, 6)->default(1);
            $table->enum('payment_terms', ['prepaid', 'collect'])->default('prepaid');
            $table->decimal('sale_rate', 18, 4)->default(0);
            $table->decimal('sale_amount', 18, 4)->default(0);
            $table->decimal('sale_amount_inr', 18, 4)->default(0);
            $table->decimal('cost_rate', 18, 4)->default(0);
            $table->decimal('cost_amount', 18, 4)->default(0);
            $table->decimal('cost_amount_inr', 18, 4)->default(0);
            $table->boolean('is_manual')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_no', 60)->unique();
            $table->foreignId('billing_entity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('financial_year_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('job_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['tax', 'proforma', 'credit_note', 'debit_note'])->default('tax');
            $table->foreignId('against_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->decimal('exchange_rate', 18, 6)->default(1);
            // Resolved by the tax-regime driver at issue time.
            $table->string('tax_regime', 40)->default('IndiaGST');
            $table->string('place_of_supply', 60)->nullable();
            $table->boolean('is_export')->default(false);
            $table->boolean('is_lut')->default(false);
            $table->boolean('is_zero_rated')->default(false);
            $table->boolean('is_reverse_charge')->default(false);
            $table->decimal('basic_total', 18, 4)->default(0);
            $table->decimal('cgst_total', 18, 4)->default(0);
            $table->decimal('sgst_total', 18, 4)->default(0);
            $table->decimal('igst_total', 18, 4)->default(0);
            $table->decimal('tds_total', 18, 4)->default(0);
            $table->decimal('round_off', 10, 4)->default(0);
            $table->decimal('grand_total', 18, 4)->default(0);
            $table->decimal('grand_total_inr', 18, 4)->default(0);
            $table->decimal('paid_amount', 18, 4)->default(0);
            $table->enum('status', ['draft', 'issued', 'part_paid', 'paid', 'cancelled'])->default('draft');
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('emailed_at')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->index(['customer_id', 'status']);
            $table->index(['billing_entity_id', 'financial_year_id']);
            $table->index('invoice_date');
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('charge_head_id')->nullable()->constrained()->nullOnDelete();
            // A job's charges can be billed to different parties line by line.
            $table->foreignId('billing_to_customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('narration_id')->nullable()->constrained()->nullOnDelete();
            $table->string('narration_text');
            $table->foreignId('hsn_sac_code_id')->nullable()->constrained()->nullOnDelete();
            $table->string('hsn_sac_code', 20)->nullable();
            $table->decimal('quantity', 18, 4)->default(1);
            $table->decimal('rate', 18, 4)->default(0);
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->decimal('exchange_rate', 18, 6)->default(1);
            $table->decimal('basic_amount', 18, 4)->default(0);
            $table->decimal('cgst_percent', 6, 3)->default(0);
            $table->decimal('cgst_amount', 18, 4)->default(0);
            $table->decimal('sgst_percent', 6, 3)->default(0);
            $table->decimal('sgst_amount', 18, 4)->default(0);
            $table->decimal('igst_percent', 6, 3)->default(0);
            $table->decimal('igst_amount', 18, 4)->default(0);
            $table->boolean('is_rcm')->default(false);
            $table->decimal('total_value', 18, 4)->default(0);
            $table->decimal('total_value_inr', 18, 4)->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_no', 60)->unique();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('billing_entity_id')->nullable()->constrained()->nullOnDelete();
            $table->date('receipt_date');
            $table->decimal('amount', 18, 4)->default(0);
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->decimal('exchange_rate', 18, 6)->default(1);
            $table->string('mode', 30)->nullable();     // NEFT / RTGS / Cheque / Cash / UPI
            $table->string('reference_no', 60)->nullable();  // UTR
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['customer_id', 'receipt_date']);
        });

        Schema::create('receipt_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 18, 4)->default(0);
            $table->timestamps();
            $table->unique(['receipt_id', 'invoice_id']);
        });

        Schema::create('vendor_payments', function (Blueprint $table) {
            $table->id();
            $table->string('payment_no', 60)->unique();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->date('payment_date');
            $table->decimal('amount', 18, 4)->default(0);
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->string('mode', 30)->nullable();
            $table->string('reference_no', 60)->nullable();
            $table->boolean('is_advance')->default(false);
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['vendor_id', 'payment_date']);
        });

        Schema::create('vendor_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_bill_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 18, 4)->default(0);
            $table->timestamps();
            $table->unique(['vendor_payment_id', 'vendor_bill_id'], 'vpa_unique');
        });

        // Uploaded files live outside the webroot; only metadata is stored here.
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->morphs('documentable');
            $table->foreignId('document_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('file_path');
            $table->string('original_name');
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedSmallInteger('version')->default(1);
            $table->date('expires_on')->nullable();
            $table->boolean('is_original_received')->default(false);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index('expires_on');
        });

        Schema::create('generated_documents', function (Blueprint $table) {
            $table->id();
            $table->morphs('documentable');
            $table->string('template_key', 60);
            $table->string('title');
            $table->string('file_path')->nullable();
            $table->json('payload')->nullable();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('compliance_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->nullable()->constrained()->nullOnDelete();
            $table->string('rule_code', 60);
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->enum('severity', ['warning', 'block'])->default('warning');
            $table->text('message');
            $table->boolean('was_overridden')->default(false);
            $table->text('override_reason')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['job_id', 'severity']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('group', 60)->default('general');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('compliance_exceptions');
        Schema::dropIfExists('generated_documents');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('vendor_payment_allocations');
        Schema::dropIfExists('vendor_payments');
        Schema::dropIfExists('receipt_allocations');
        Schema::dropIfExists('receipts');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('cost_sheet_lines');
        Schema::dropIfExists('cost_sheets');
        Schema::dropIfExists('expense_entries');
        Schema::dropIfExists('vendor_bills');
        Schema::dropIfExists('detention_entries');
    }
};
