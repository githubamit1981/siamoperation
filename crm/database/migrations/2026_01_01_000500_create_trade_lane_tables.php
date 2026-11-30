<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Milestone template = an ordered chain, per mode and optionally per lane.
        Schema::create('milestone_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('operation_type', 20);   // road / rail / sea / air
            $table->enum('shipment_type', ['export', 'import', 'both'])->default('both');
            $table->text('description')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['operation_type', 'shipment_type']);
        });

        Schema::create('milestone_template_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('milestone_template_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('code', 40);               // reporting, loading, kt_entry ...
            $table->string('name');
            $table->boolean('captures_time')->default(false);
            $table->boolean('captures_reference')->default(false);
            $table->string('reference_label')->nullable();  // "Kalitala Entry Serial No"
            $table->boolean('is_mandatory')->default(true);
            // Ageing threshold for stuck-vehicle alerts (F-VEH-04).
            $table->unsignedSmallInteger('alert_after_hours')->nullable();
            $table->unsignedSmallInteger('planned_offset_days')->nullable();
            // Marks the milestone that starts / ends the detention clock.
            $table->boolean('is_detention_start')->default(false);
            $table->boolean('is_detention_end')->default(false);
            $table->timestamps();
            $table->unique(['milestone_template_id', 'sequence']);
            $table->index('code');
        });

        Schema::create('document_checklist_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('operation_type', 20)->nullable();
            $table->enum('shipment_type', ['export', 'import', 'both'])->default('both');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('document_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_checklist_template_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_type_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_mandatory')->default(true);
            $table->boolean('blocks_billing')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // The mechanism that makes worldwide coverage configuration, not code.
        Schema::create('trade_lanes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 40)->nullable()->unique();
            $table->foreignId('origin_country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->foreignId('origin_port_id')->nullable()->constrained('ports')->nullOnDelete();
            $table->foreignId('destination_country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->foreignId('destination_port_id')->nullable()->constrained('ports')->nullOnDelete();
            $table->string('operation_type', 20);
            $table->enum('shipment_type', ['export', 'import', 'both'])->default('both');
            $table->foreignId('milestone_template_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('document_checklist_template_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('default_incoterm_id')->nullable()->constrained('incoterms')->nullOnDelete();
            $table->unsignedSmallInteger('transit_days')->nullable();
            $table->json('compliance_rules')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['origin_country_id', 'destination_country_id', 'operation_type'], 'trade_lanes_route_idx');
        });

        // Per-country requirement flags (F-CMP-03).
        Schema::create('country_rule_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained()->cascadeOnDelete();
            $table->boolean('requires_certificate_of_origin')->default(false);
            $table->boolean('requires_fumigation')->default(false);
            $table->boolean('requires_phyto')->default(false);
            $table->boolean('requires_preshipment_inspection')->default(false);
            $table->boolean('requires_import_licence')->default(false);
            $table->json('permitted_incoterms')->nullable();
            $table->text('packaging_rules')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique('country_id');
        });

        // Detention rules. The client runs two independent rate cards per movement:
        // one payable to the transporter (cost) and one billable to the customer (sale).
        Schema::create('detention_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('side', ['payable', 'billable']);
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('vehicle_type_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('trade_lane_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('free_days')->default(0);
            // Slab 1 runs for slab1_days, then slab 2 runs to unloading.
            $table->unsignedSmallInteger('slab1_days')->default(5);
            $table->decimal('slab1_rate_per_day', 18, 4)->default(0);
            $table->decimal('slab2_rate_per_day', 18, 4)->default(0);
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['side', 'effective_from']);
        });

        Schema::create('parking_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('port_id')->nullable()->constrained()->nullOnDelete();  // Kalitala / CWC
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('vehicle_type_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('rate_per_day', 18, 4)->default(0);
            $table->unsignedSmallInteger('free_hours')->default(0);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        // Transporter rate card keyed on lane + vehicle type, carrying its own
        // detention terms - mirrors the client's TRANSPORT COST sheet.
        Schema::create('transport_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('loading_point')->nullable();
            $table->string('delivery_point')->nullable();
            $table->foreignId('trade_lane_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('transport_cost', 18, 4)->default(0);
            $table->unsignedSmallInteger('detention_free_days')->default(0);
            $table->decimal('detention_slab1_rate', 18, 4)->default(0);
            $table->decimal('detention_slab2_rate', 18, 4)->default(0);
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['vendor_id', 'vehicle_type_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_rates');
        Schema::dropIfExists('parking_rates');
        Schema::dropIfExists('detention_rules');
        Schema::dropIfExists('country_rule_profiles');
        Schema::dropIfExists('trade_lanes');
        Schema::dropIfExists('document_checklist_items');
        Schema::dropIfExists('document_checklist_templates');
        Schema::dropIfExists('milestone_template_items');
        Schema::dropIfExists('milestone_templates');
    }
};
