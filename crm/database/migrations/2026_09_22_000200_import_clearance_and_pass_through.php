<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A pass-through charge is paid on the customer's behalf and billed to them at cost (duty, delivery order, CFS).
        Schema::table('charge_heads', function (Blueprint $table) {
            $table->boolean('is_pass_through')->default(false)->after('is_parking');
        });

        if (! DB::table('charge_heads')->where('code', 'DUTY')->exists()) {
            DB::table('charge_heads')->insert([
                'name' => 'Customs Duty (pass-through)', 'code' => 'DUTY', 'applies_to' => 'both', 'default_basis' => 'lumpsum',
                'is_pass_through' => true, 'sort_order' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        DB::table('charge_heads')->whereIn('code', ['DO', 'CFS'])->update(['is_pass_through' => true]);

        // The stages of clearing an import, and the port free time that decides when demurrage starts.
        Schema::table('jobs', function (Blueprint $table) {
            $table->foreignId('shipping_line_id')->nullable()->constrained('vendors')->nullOnDelete();
            $table->string('igm_no', 60)->nullable();
            $table->date('igm_date')->nullable();
            $table->date('discharge_on')->nullable();
            $table->decimal('duty_amount', 18, 4)->nullable();
            $table->date('duty_paid_on')->nullable();
            $table->date('examination_on')->nullable();
            $table->date('out_of_charge_on')->nullable();
            $table->string('do_no', 60)->nullable();
            $table->date('do_date')->nullable();
            $table->string('cfs_name')->nullable();
            $table->date('cfs_in_on')->nullable();
            $table->date('cfs_out_on')->nullable();
            $table->unsignedSmallInteger('port_free_days')->nullable();
            $table->decimal('demurrage_per_day', 18, 4)->nullable();
        });

        Schema::create('port_free_time_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();   // the shipping line
            $table->foreignId('port_id')->nullable()->constrained('ports')->nullOnDelete();
            $table->string('unit_type', 30)->nullable();                                 // 20GP, 40HC ... empty means any
            $table->unsignedSmallInteger('free_days');
            $table->decimal('rate_per_day', 18, 4)->default(0);                          // per container per day once free time is over
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['vendor_id', 'port_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('port_free_time_rules');

        Schema::table('jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shipping_line_id');
            $table->dropColumn(['igm_no', 'igm_date', 'discharge_on', 'duty_amount', 'duty_paid_on', 'examination_on', 'out_of_charge_on', 'do_no', 'do_date', 'cfs_name', 'cfs_in_on', 'cfs_out_on', 'port_free_days', 'demurrage_per_day']);
        });

        Schema::table('charge_heads', function (Blueprint $table) {
            $table->dropColumn('is_pass_through');
        });
    }
};
