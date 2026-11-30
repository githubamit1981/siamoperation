<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->string('quotation_no', 60)->unique();
            $table->unsignedSmallInteger('version')->default(1);
            $table->foreignId('parent_quotation_id')->nullable()->constrained('quotations')->nullOnDelete();
            $table->foreignId('billing_entity_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('financial_year_id')->nullable()->constrained()->nullOnDelete();
            $table->date('quotation_date');
            $table->date('valid_until')->nullable();
            // Sale quotation to a customer, or a rate enquiry to a transporter.
            $table->enum('direction', ['sale', 'purchase'])->default('sale');
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('trade_lane_id')->nullable()->constrained()->nullOnDelete();
            $table->string('operation_type', 20);
            $table->enum('shipment_type', ['export', 'import'])->default('export');
            $table->foreignId('cargo_id')->nullable()->constrained('cargoes')->nullOnDelete();
            $table->foreignId('vehicle_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('loading_point')->nullable();
            $table->string('delivery_point')->nullable();
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->decimal('exchange_rate', 18, 6)->default(1);
            $table->decimal('subtotal', 18, 4)->default(0);
            $table->decimal('tax_total', 18, 4)->default(0);
            $table->decimal('grand_total', 18, 4)->default(0);
            $table->enum('status', ['draft', 'sent', 'approved', 'rejected', 'expired', 'converted'])->default('draft');
            $table->text('terms')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('viewed_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'quotation_date']);
        });

        Schema::create('quotation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('charge_head_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->string('basis', 30)->default('per_vehicle');
            $table->decimal('quantity', 18, 4)->default(1);
            $table->decimal('rate', 18, 4)->default(0);
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->decimal('exchange_rate', 18, 6)->default(1);
            $table->decimal('amount', 18, 4)->default(0);
            $table->decimal('amount_inr', 18, 4)->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('quotation_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->text('reason')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no', 60)->unique();
            $table->date('job_date');
            $table->foreignId('financial_year_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('billing_entity_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('quotation_id')->nullable()->constrained()->nullOnDelete();

            $table->enum('shipment_type', ['export', 'import'])->default('export');
            $table->string('operation_type', 20);   // road / rail / sea / air

            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('consignee_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('billing_to_customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_order_no', 60)->nullable();
            $table->string('work_order_no', 60)->nullable();
            $table->date('work_order_date')->nullable();
            $table->string('supplier_name')->nullable();

            $table->foreignId('trade_lane_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('milestone_template_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('incoterm_id')->nullable()->constrained('incoterms')->nullOnDelete();

            // Cargo
            $table->foreignId('cargo_id')->nullable()->constrained('cargoes')->nullOnDelete();
            $table->string('item_details')->nullable();
            $table->foreignId('hsn_sac_code_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('gross_weight', 14, 4)->nullable();
            $table->decimal('net_weight', 14, 4)->nullable();
            $table->enum('weight_type', ['KGS', 'MTS'])->default('MTS');
            $table->unsignedInteger('no_of_packages')->nullable();
            $table->string('packing_type', 60)->nullable();
            $table->decimal('volume', 14, 4)->nullable();

            // Value
            $table->decimal('invoice_value', 18, 4)->nullable();
            $table->decimal('fob_value', 18, 4)->nullable();
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->decimal('exchange_rate', 18, 6)->default(1);

            $table->string('lc_number', 60)->nullable();
            $table->date('lc_date')->nullable();
            $table->string('po_number', 60)->nullable();
            $table->string('bank_cn_number', 60)->nullable();
            $table->date('bank_cn_date')->nullable();

            // Route
            $table->foreignId('loading_point_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('delivery_point_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('transhipment_point_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('port_of_loading_id')->nullable()->constrained('ports')->nullOnDelete();
            $table->foreignId('port_of_discharge_id')->nullable()->constrained('ports')->nullOnDelete();
            $table->foreignId('place_of_delivery_id')->nullable()->constrained('ports')->nullOnDelete();
            $table->boolean('has_transhipment')->default(false);

            // Carriage
            $table->foreignId('transporter_id')->nullable()->constrained('vendors')->nullOnDelete();
            $table->unsignedSmallInteger('no_of_vehicles')->default(0);
            $table->string('carrier_name')->nullable();
            $table->string('vessel_name')->nullable();
            $table->string('voyage_no', 60)->nullable();
            $table->string('hbl_awb_cn_no', 60)->nullable();
            $table->date('hbl_awb_cn_date')->nullable();
            $table->string('mawb_no', 60)->nullable();
            $table->foreignId('coloader_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->string('rake_no', 60)->nullable();
            $table->string('wagon_no', 60)->nullable();
            $table->string('container_no', 60)->nullable();
            $table->string('container_type', 40)->nullable();

            // Customs
            $table->string('sb_no', 60)->nullable();          // export
            $table->date('sb_date')->nullable();
            $table->string('be_no', 60)->nullable();          // import
            $table->date('be_date')->nullable();
            $table->date('leo_date')->nullable();             // Let Export Order
            $table->time('leo_time')->nullable();
            $table->date('export_date')->nullable();

            $table->boolean('fumigation_required')->default(false);
            $table->boolean('phyto_required')->default(false);
            $table->boolean('coo_required')->default(false);

            $table->enum('status', [
                'draft', 'confirmed', 'in_transit', 'under_clearance',
                'delivered', 'docs_pending', 'billing_pending', 'billed', 'closed', 'cancelled',
            ])->default('draft');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['financial_year_id', 'job_no']);
            $table->index(['customer_id', 'status']);
            $table->index(['operation_type', 'shipment_type', 'status']);
            $table->index('job_date');
        });

        // Multi-invoice entry per job (commercial + tax).
        Schema::create('job_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['commercial', 'tax'])->default('commercial');
            $table->string('invoice_no', 60);
            $table->date('invoice_date')->nullable();
            $table->decimal('value', 18, 4)->nullable();
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->timestamps();
            $table->index(['job_id', 'type']);
        });

        Schema::create('job_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->text('reason')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['job_id', 'created_at']);
        });

        Schema::create('job_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->boolean('is_internal')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('job_vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->string('vehicle_no', 40);
            // The client's data carries a second registration for the border leg
            // (e.g. MH40BG5077/WB270786) - modelled explicitly rather than free text.
            $table->string('transhipment_vehicle_no', 40)->nullable();
            $table->foreignId('vehicle_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('vehicle_size', 30)->nullable();
            $table->foreignId('transporter_id')->nullable()->constrained('vendors')->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained()->nullOnDelete();
            $table->string('driver_name')->nullable();
            $table->string('driver_mobile', 30)->nullable();
            $table->string('driver_licence_no', 40)->nullable();
            $table->string('rc_book_no', 40)->nullable();
            $table->string('owner_pan', 20)->nullable();

            $table->decimal('weight', 14, 4)->nullable();
            $table->enum('weight_type', ['KGS', 'MTS'])->default('MTS');
            $table->unsignedInteger('no_of_packages')->nullable();

            $table->string('lr_no', 60)->nullable();
            $table->date('lr_date')->nullable();
            $table->string('cn_no', 60)->nullable();
            $table->date('cn_date')->nullable();
            $table->string('way_bill_no', 60)->nullable();
            $table->date('way_bill_valid_until')->nullable();
            $table->string('kt_entry_serial_no', 60)->nullable();

            $table->foreignId('loading_point_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('delivery_point_id')->nullable()->constrained('locations')->nullOnDelete();

            $table->enum('status', ['planned', 'placed', 'loaded', 'in_transit', 'at_border', 'delivered', 'cancelled'])
                ->default('planned');
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['job_id', 'vehicle_no']);
            $table->index('vehicle_no');
        });

        // Planned vs actual per milestone, per vehicle (F-VEH-02).
        Schema::create('job_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_vehicle_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('milestone_template_item_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('code', 40);
            $table->string('name');
            $table->date('planned_date')->nullable();
            $table->date('actual_date')->nullable();
            $table->time('actual_time')->nullable();
            $table->string('reference_no', 60)->nullable();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->boolean('is_completed')->default(false);
            $table->text('remarks')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['job_vehicle_id', 'sequence']);
            $table->index(['code', 'actual_date']);
        });

        Schema::create('job_milestone_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_milestone_id')->constrained()->cascadeOnDelete();
            $table->date('old_date')->nullable();
            $table->date('new_date')->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // LR stationery control register - books/serials issued to staff,
        // then consumed by a job vehicle.
        Schema::create('lr_register', function (Blueprint $table) {
            $table->id();
            $table->string('lr_no', 60)->unique();
            $table->unsignedInteger('serial_no')->nullable();
            $table->foreignId('issued_to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('issued_on')->nullable();
            $table->foreignId('job_vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->date('used_on')->nullable();
            $table->enum('status', ['blank', 'issued', 'used', 'cancelled'])->default('blank');
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('parking_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('port_id')->nullable()->constrained()->nullOnDelete();   // Kalitala / CWC
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete(); // parking vendor
            $table->string('slip_no', 60)->nullable();
            $table->date('entry_date')->nullable();
            $table->date('exit_date')->nullable();
            $table->decimal('amount', 18, 4)->default(0);
            $table->boolean('is_billable')->default(true);
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->index(['job_vehicle_id', 'port_id']);
        });

        // Dated dispatch/receipt tracking for originals (the client's Docs Submission sheet).
        Schema::create('document_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('document_type_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('state', ['pending', 'received', 'sent', 'acknowledged'])->default('pending');
            $table->date('received_on')->nullable();
            $table->date('sent_on')->nullable();
            $table->string('sent_mode', 30)->nullable();    // EMAIL / COURIER / HAND
            $table->date('ho_received_on')->nullable();
            $table->string('reference_no', 60)->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->index(['job_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_submissions');
        Schema::dropIfExists('parking_entries');
        Schema::dropIfExists('lr_register');
        Schema::dropIfExists('job_milestone_history');
        Schema::dropIfExists('job_milestones');
        Schema::dropIfExists('job_vehicles');
        Schema::dropIfExists('job_notes');
        Schema::dropIfExists('job_status_history');
        Schema::dropIfExists('job_invoices');
        Schema::dropIfExists('jobs');
        Schema::dropIfExists('quotation_status_history');
        Schema::dropIfExists('quotation_lines');
        Schema::dropIfExists('quotations');
    }
};
