<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A road truck's trip freight, entered in the job's Cost and Sell tab, becomes that job's "Transport freight" expense.
 * The expense remembers its LR, so changing the freight updates the same expense instead of adding another.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_entries', function (Blueprint $table) {
            $table->foreignId('lr_register_id')->nullable()->after('job_vehicle_id')->constrained('lr_register')->nullOnDelete();
        });

        // Expenses already booked for an LR's trip freight (named "Trip freight, LR <number> ...") are linked to it.
        $trans = DB::table('charge_heads')->where('code', 'TRANS')->value('id');
        if ($trans) {
            foreach (DB::table('lr_register')->whereNotNull('job_id')->whereNotNull('trip_freight')->get(['id', 'lr_no', 'job_id']) as $lr) {
                DB::table('expense_entries')->whereNull('lr_register_id')->whereNull('deleted_at')
                    ->where('job_id', $lr->job_id)->where('charge_head_id', $trans)
                    ->where('narration_text', 'like', 'Trip freight, LR ' . $lr->lr_no . '%')
                    ->limit(1)->update(['lr_register_id' => $lr->id]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('expense_entries', fn (Blueprint $table) => $table->dropConstrainedForeignId('lr_register_id'));
    }
};
