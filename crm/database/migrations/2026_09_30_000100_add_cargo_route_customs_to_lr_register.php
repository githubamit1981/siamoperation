<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * For road jobs the cargo, route and customs details are entered per truck on the LR rather than
 * on the job (sea, air and rail jobs keep them on the job, since they have no LR). Column types
 * mirror the job's, because a saved LR fills the job's empty fields from these.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lr_register', function (Blueprint $table) {
            // Cargo and route
            $table->foreignId('cargo_id')->nullable()->after('goods_description')->constrained('cargoes')->nullOnDelete();
            $table->decimal('volume', 14, 4)->nullable()->after('charged_weight');
            $table->string('transhipment_place', 120)->nullable()->after('to_place');
            $table->date('export_date')->nullable()->after('transhipment_place');

            // Customs and compliance
            $table->string('sb_no', 60)->nullable()->after('eway_bill_valid_until');
            $table->date('sb_date')->nullable()->after('sb_no');
            $table->string('be_no', 60)->nullable()->after('sb_date');
            $table->date('be_date')->nullable()->after('be_no');
            $table->date('leo_date')->nullable()->after('be_date');
            $table->time('leo_time')->nullable()->after('leo_date');
            $table->foreignId('incoterm_id')->nullable()->after('leo_time')->constrained('incoterms')->nullOnDelete();
            $table->boolean('is_dangerous')->default(false)->after('incoterm_id');
            $table->string('imo_class', 10)->nullable()->after('is_dangerous');
            $table->string('un_number', 10)->nullable()->after('imo_class');
            $table->boolean('is_reefer')->default(false)->after('un_number');
            $table->decimal('reefer_temp_c', 5, 1)->nullable()->after('is_reefer');
            $table->boolean('fumigation_required')->default(false)->after('reefer_temp_c');
            $table->boolean('phyto_required')->default(false)->after('fumigation_required');
            $table->boolean('coo_required')->default(false)->after('phyto_required');
            $table->boolean('has_transhipment')->default(false)->after('coo_required');
        });
    }

    public function down(): void
    {
        Schema::table('lr_register', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cargo_id');
            $table->dropConstrainedForeignId('incoterm_id');
            $table->dropColumn([
                'volume', 'transhipment_place', 'export_date', 'sb_no', 'sb_date', 'be_no', 'be_date', 'leo_date', 'leo_time',
                'is_dangerous', 'imo_class', 'un_number', 'is_reefer', 'reefer_temp_c',
                'fumigation_required', 'phyto_required', 'coo_required', 'has_transhipment',
            ]);
        });
    }
};
