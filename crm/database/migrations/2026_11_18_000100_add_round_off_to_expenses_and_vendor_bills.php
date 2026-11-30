<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A cost's total is rounded to the rupee (the job's cost plan); the difference from basic plus GST is kept as round-off, so
     * basic + GST + round-off always equals the total. A vendor bill made from those rows carries the sum of their round-offs.
     */
    public function up(): void
    {
        Schema::table('expense_entries', function (Blueprint $table) {
            $table->decimal('round_off', 18, 4)->default(0)->after('igst_amount');
        });

        // A bill made from the cost plan's rows follows them; one typed on the Vendor bills screen keeps its own amounts.
        Schema::table('vendor_bills', function (Blueprint $table) {
            $table->decimal('round_off', 18, 4)->default(0)->after('igst_amount');
            $table->boolean('from_cost_plan')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('expense_entries', fn (Blueprint $table) => $table->dropColumn('round_off'));
        Schema::table('vendor_bills', fn (Blueprint $table) => $table->dropColumn(['round_off', 'from_cost_plan']));
    }
};
