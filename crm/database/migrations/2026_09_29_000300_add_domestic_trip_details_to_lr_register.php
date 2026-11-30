<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the domestic transport sheet (DOMESTIC DATA.xls) records per LR, kept on the LR itself:
 * the customer's references for the consignment, and the money owed to the transporter for the trip.
 *
 * LR numbers are now issued automatically as the year and a 7-digit running number
 * (26270000001), which no longer fits the old 32-bit serial column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lr_register', function (Blueprint $table) {
            $table->unsignedBigInteger('serial_no')->nullable()->change();

            // Customer references
            $table->string('lr_type', 10)->nullable()->after('lr_date');           // C1 / C2
            $table->string('bid_lot', 30)->nullable()->after('lr_type');
            $table->string('trip_no', 60)->nullable()->after('bid_lot');
            $table->string('so_sto_no', 120)->nullable()->after('trip_no');
            $table->string('billing_document_no', 60)->nullable()->after('so_sto_no');
            $table->string('delivery_number', 60)->nullable()->after('billing_document_no');
            $table->string('shipment_no', 60)->nullable()->after('delivery_number');
            $table->string('customer_invoice_no', 60)->nullable()->after('shipment_no');
            $table->date('customer_invoice_date')->nullable()->after('customer_invoice_no');
            $table->date('indent_date')->nullable()->after('customer_invoice_date');
            $table->foreignId('indented_vehicle_type_id')->nullable()->after('indent_date')->constrained('vehicle_types')->nullOnDelete();
            $table->string('drop_point', 20)->nullable()->after('indented_vehicle_type_id');  // 1st point / 2nd point
            $table->string('contact_details', 191)->nullable()->after('drop_point');

            // Transporter money
            $table->foreignId('transporter_id')->nullable()->after('contact_details')->constrained('vendors')->nullOnDelete();
            $table->boolean('tds_declaration_received')->default(false)->after('transporter_id');
            $table->decimal('trip_freight', 12, 2)->nullable()->after('tds_declaration_received');
            $table->decimal('advance_percent', 5, 2)->nullable()->after('trip_freight');
            $table->decimal('tds_percent', 6, 3)->nullable()->after('advance_percent');
            $table->decimal('tds_amount', 12, 2)->nullable()->after('tds_percent');
            $table->decimal('advance_payable', 12, 2)->nullable()->after('tds_amount');
            $table->decimal('advance_paid', 12, 2)->nullable()->after('advance_payable');
            $table->date('advance_paid_on')->nullable()->after('advance_paid');
            $table->decimal('debit_amount', 12, 2)->nullable()->after('advance_paid_on');
            $table->string('debit_remarks', 191)->nullable()->after('debit_amount');
            $table->decimal('balance_payable', 12, 2)->nullable()->after('debit_remarks');
            $table->date('balance_paid_on')->nullable()->after('balance_payable');
            $table->string('vendor_bill_no', 60)->nullable()->after('balance_paid_on');
            $table->date('vendor_bill_date')->nullable()->after('vendor_bill_no');
            $table->decimal('bid_rate_per_mt', 12, 2)->nullable()->after('vendor_bill_date');
            $table->decimal('booking_rate_per_mt', 12, 2)->nullable()->after('bid_rate_per_mt');
            $table->decimal('bid_difference_per_mt', 12, 2)->nullable()->after('booking_rate_per_mt');
            $table->decimal('bid_gain_loss', 12, 2)->nullable()->after('bid_difference_per_mt');
        });
    }

    public function down(): void
    {
        Schema::table('lr_register', function (Blueprint $table) {
            $table->dropConstrainedForeignId('indented_vehicle_type_id');
            $table->dropConstrainedForeignId('transporter_id');
            $table->dropColumn([
                'lr_type', 'bid_lot', 'trip_no', 'so_sto_no', 'billing_document_no', 'delivery_number', 'shipment_no',
                'customer_invoice_no', 'customer_invoice_date', 'indent_date', 'drop_point', 'contact_details',
                'tds_declaration_received', 'trip_freight', 'advance_percent', 'tds_percent', 'tds_amount', 'advance_payable',
                'advance_paid', 'advance_paid_on', 'debit_amount', 'debit_remarks', 'balance_payable', 'balance_paid_on',
                'vendor_bill_no', 'vendor_bill_date', 'bid_rate_per_mt', 'booking_rate_per_mt', 'bid_difference_per_mt', 'bid_gain_loss',
            ]);
            // serial_no stays 64-bit: numbers above 4,294,967,295 may already be stored.
        });
    }
};
