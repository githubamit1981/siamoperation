<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Lorry Receipt is a statutory document, not just a number.
 *
 * `lr_register` already controls the pre-printed serials (blank → issued →
 * used). These columns hold the document itself, so one LR number carries one
 * consignment note, matching the client's printed form exactly.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lr_register', function (Blueprint $table) {
            $table->foreignId('billing_entity_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->foreignId('job_id')->nullable()->after('job_vehicle_id')->constrained()->nullOnDelete();
            $table->date('lr_date')->nullable()->after('used_on');

            // Consignor and consignee are typed free-form: the counterparty on
            // an LR is often a branch or a care-of address that is not worth a
            // master record, as the client's own LRs show.
            $table->string('consignor_name')->nullable();
            $table->text('consignor_address')->nullable();
            $table->string('consignor_gstin', 20)->nullable();
            $table->string('consignee_name')->nullable();
            $table->text('consignee_address')->nullable();
            $table->string('consignee_gstin', 20)->nullable();

            // "Address of Deliver Door / Godown" on the printed form.
            $table->string('delivery_at_name')->nullable();
            $table->text('delivery_at_address')->nullable();
            $table->string('delivery_at_state', 60)->nullable();

            $table->string('from_place', 120)->nullable();
            $table->string('to_place', 120)->nullable();
            $table->string('vehicle_no', 40)->nullable();
            $table->string('eway_bill_no', 60)->nullable();
            $table->date('eway_bill_valid_until')->nullable();

            // Goods
            $table->string('packages_count', 60)->nullable();   // "1200 BAGS"
            $table->text('goods_description')->nullable();
            $table->decimal('actual_weight', 14, 3)->nullable();
            $table->decimal('charged_weight', 14, 3)->nullable();
            $table->string('weight_unit', 10)->default('KGS');
            // The form prints the literal word "Fixed" when the rate is not
            // struck on weight, so that is stored rather than inferred.
            $table->boolean('weight_is_fixed')->default(true);
            $table->string('order_no', 60)->nullable();
            $table->date('order_date')->nullable();

            // Risk and demurrage terms as printed.
            $table->enum('risk_type', ['owner', 'carrier'])->default('owner');
            $table->string('insurance_note')->nullable();
            $table->unsignedSmallInteger('demurrage_after_days')->nullable();
            $table->decimal('demurrage_rate_per_qtl', 12, 2)->nullable();

            // Charge block down the right of the form.
            $table->decimal('freight', 14, 2)->default(0);
            $table->decimal('hamali_charge', 14, 2)->default(0);
            $table->decimal('surcharge', 14, 2)->default(0);
            $table->decimal('statistical_charge', 14, 2)->default(0);
            $table->decimal('risk_charge', 14, 2)->default(0);
            $table->decimal('gst_charge', 14, 2)->default(0);
            $table->decimal('total_charge', 14, 2)->default(0);
            $table->enum('freight_terms', ['paid', 'to_pay', 'tbb'])->default('to_pay');

            $table->decimal('declared_value', 18, 2)->nullable();
            $table->string('declared_value_currency', 3)->nullable();

            $table->index('lr_date');
            $table->index('vehicle_no');
        });
    }

    public function down(): void
    {
        Schema::table('lr_register', function (Blueprint $table) {
            $table->dropForeign(['billing_entity_id']);
            $table->dropForeign(['job_id']);
            $table->dropColumn([
                'billing_entity_id', 'job_id', 'lr_date',
                'consignor_name', 'consignor_address', 'consignor_gstin',
                'consignee_name', 'consignee_address', 'consignee_gstin',
                'delivery_at_name', 'delivery_at_address', 'delivery_at_state',
                'from_place', 'to_place', 'vehicle_no', 'eway_bill_no', 'eway_bill_valid_until',
                'packages_count', 'goods_description', 'actual_weight', 'charged_weight',
                'weight_unit', 'weight_is_fixed', 'order_no', 'order_date',
                'risk_type', 'insurance_note', 'demurrage_after_days', 'demurrage_rate_per_qtl',
                'freight', 'hamali_charge', 'surcharge', 'statistical_charge',
                'risk_charge', 'gst_charge', 'total_charge', 'freight_terms',
                'declared_value', 'declared_value_currency',
            ]);
        });
    }
};
