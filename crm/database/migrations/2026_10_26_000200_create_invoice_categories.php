<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bill types (invoice categories): a job is billed on one bill per type (Service, Transport, Transport exempted,
 * Reimbursement), each with its own number series, GST process, title and declaration. Charge heads say which type they
 * normally go on; an invoice line remembers the cost-sheet line it bills, so nothing is billed twice. The invoice also
 * gains the ship-to party and the header details printed on the bill. Only additions: old invoices have no type and
 * keep working as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->string('pdf_title', 120);
            $table->string('prefix', 20);                       // SLCF/ — the number prints as {prefix}{FY}/{SEQ}
            $table->string('gst_process', 10)->default('slcf'); // slcf (GST by SAC), gta, exempt, none
            $table->string('hsn_sac_code', 20)->nullable();     // printed instead of the charge's own SAC (exempt transport: 996511)
            $table->text('declaration')->nullable();
            $table->boolean('e_invoice')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('charge_heads', function (Blueprint $table) {
            $table->foreignId('invoice_category_id')->nullable()->after('hsn_sac_code_id')->constrained('invoice_categories')->nullOnDelete();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('invoice_category_id')->nullable()->after('type')->constrained('invoice_categories')->nullOnDelete();
            $table->string('gta_option', 10)->nullable()->after('is_reverse_charge');   // rcm5, fwd5, fwd12
            $table->text('exemption_text')->nullable()->after('gta_option');
            $table->foreignId('exemption_confirmed_by')->nullable()->after('exemption_text')->constrained('users')->nullOnDelete();
            $table->foreignId('consignee_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
            // The header grid printed on the bill.
            $table->string('ref_no', 100)->nullable();
            $table->date('ref_date')->nullable();
            $table->string('buyer_order_no', 100)->nullable();
            $table->date('buyer_order_date')->nullable();
            $table->string('dispatch_doc_no', 191)->nullable();
            $table->string('dispatched_through', 120)->nullable();
            $table->string('bl_lr_no', 100)->nullable();
            $table->string('payment_terms', 100)->nullable();
            $table->string('other_references', 191)->nullable();
            $table->string('destination', 120)->nullable();
            $table->string('vehicle_no', 120)->nullable();
            $table->text('terms_of_delivery')->nullable();
            $table->string('delivery_note', 100)->nullable();
            $table->date('delivery_note_date')->nullable();
            $table->text('signed_qr')->nullable();
        });

        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->foreignId('cost_sheet_line_id')->nullable()->after('charge_head_id')->constrained('cost_sheet_lines')->nullOnDelete();
            $table->text('details')->nullable()->after('narration_text');
        });

        Schema::table('billing_entities', function (Blueprint $table) {
            $table->string('udyam_no', 60)->nullable()->after('iec');
            $table->string('contact_numbers', 191)->nullable()->after('phone');
            $table->string('jurisdiction', 120)->nullable()->after('invoice_footer');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->string('default_gta_option', 10)->nullable();
        });

        $now = now();
        $standard = 'We declare that this invoice shows the actual price of the goods described and that all particulars are true and correct.';

        DB::table('invoice_categories')->insert([
            ['code' => 'SERVICE', 'name' => 'Service Invoice', 'pdf_title' => 'Service Invoice', 'prefix' => 'SLCF/', 'gst_process' => 'slcf', 'hsn_sac_code' => null,
                'declaration' => $standard, 'e_invoice' => true, 'sort_order' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'TRANSPORT', 'name' => 'Transport Service Invoice', 'pdf_title' => 'Transport Service Invoice', 'prefix' => 'SLTR/', 'gst_process' => 'gta', 'hsn_sac_code' => null,
                'declaration' => $standard, 'e_invoice' => true, 'sort_order' => 2, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'TRANSPORT_EXEMPT', 'name' => 'Transport Service (Exempted Item)', 'pdf_title' => 'Transport Service (Exempted Item)', 'prefix' => 'SLTR/E/', 'gst_process' => 'exempt', 'hsn_sac_code' => '996511',
                'declaration' => 'The services provided by a Goods Transport Agency (GTA) by way of transport in a goods carriage of certain specified goods are exempt from GST under Notification No. 12/2017-Central Tax (Rate) dated 28.06.2017 (at serial number 21 of the notification).',
                'e_invoice' => false, 'sort_order' => 3, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'REIMBURSEMENT', 'name' => 'Reimbursement Bill', 'pdf_title' => 'Reimbursement Bill', 'prefix' => 'SLR/', 'gst_process' => 'none', 'hsn_sac_code' => null,
                'declaration' => $standard, 'e_invoice' => false, 'sort_order' => 4, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        // Each charge head's usual bill: transport on Transport, money paid for the customer on Reimbursement, the rest on Service.
        $ids = DB::table('invoice_categories')->pluck('id', 'code');
        DB::table('charge_heads')->update(['invoice_category_id' => $ids['SERVICE']]);
        DB::table('charge_heads')->where('code', 'TRANS')->update(['invoice_category_id' => $ids['TRANSPORT']]);
        DB::table('charge_heads')->where('is_pass_through', true)->update(['invoice_category_id' => $ids['REIMBURSEMENT']]);

        // SAC codes used on the bills that the master did not have yet.
        foreach ([
            ['996511', 'Road transport services of goods (exempted)', 0, 0, 0],
            ['996712', 'Customs house agency services', 9, 9, 18],
            ['999512', 'Survey and other professional services', 9, 9, 18],
        ] as [$code, $description, $cgst, $sgst, $igst]) {
            if (! DB::table('hsn_sac_codes')->where('code', $code)->exists()) {
                DB::table('hsn_sac_codes')->insert(['code' => $code, 'type' => 'sac', 'description' => $description, 'cgst_percent' => $cgst, 'sgst_percent' => $sgst,
                    'igst_percent' => $igst, 'rcm_percent' => 0, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        DB::table('billing_entities')->whereNull('jurisdiction')->update(['jurisdiction' => 'SUBJECT TO KOLKATA JURISDICTION']);
    }

    public function down(): void
    {
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('default_gta_option'));
        Schema::table('billing_entities', fn (Blueprint $table) => $table->dropColumn(['udyam_no', 'contact_numbers', 'jurisdiction']));
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cost_sheet_line_id');
            $table->dropColumn('details');
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invoice_category_id');
            $table->dropConstrainedForeignId('exemption_confirmed_by');
            $table->dropConstrainedForeignId('consignee_id');
            $table->dropColumn(['gta_option', 'exemption_text', 'ref_no', 'ref_date', 'buyer_order_no', 'buyer_order_date', 'dispatch_doc_no', 'dispatched_through',
                'bl_lr_no', 'payment_terms', 'other_references', 'destination', 'vehicle_no', 'terms_of_delivery', 'delivery_note', 'delivery_note_date', 'signed_qr']);
        });
        Schema::table('charge_heads', fn (Blueprint $table) => $table->dropConstrainedForeignId('invoice_category_id'));
        Schema::dropIfExists('invoice_categories');
    }
};
