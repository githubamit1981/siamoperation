<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Managing the sell from the job's Cost and Sell tab, and advances.
 *  - cost_sheet_lines.line_key: which derived row a line is (charge head, vehicle type), so a sell rate Admin changed
 *    is put back on that row every time the cost sheet is rebuilt.
 *  - job_sell_changes: each sell rate Admin changed and each extra sell charge Admin added, with the reason.
 *  - receipts.job_id: money received before the work (an advance) is tied to its job, and applied to the job's
 *    invoice when it is issued.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cost_sheet_lines', function (Blueprint $table) {
            $table->string('line_key', 191)->nullable()->after('sort_order');
        });

        Schema::create('job_sell_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // rate, extra
            $table->string('line_key', 191)->nullable();
            $table->foreignId('charge_head_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description', 191);
            $table->decimal('quantity', 14, 4)->default(1);
            $table->decimal('old_rate', 18, 4)->nullable();
            $table->decimal('new_rate', 18, 4);
            $table->string('reason', 500);
            $table->foreignId('cost_sheet_line_id')->nullable()->constrained('cost_sheet_lines')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['job_id', 'kind']);
        });

        Schema::table('receipts', function (Blueprint $table) {
            $table->foreignId('job_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('job_id');
        });
        Schema::dropIfExists('job_sell_changes');
        Schema::table('cost_sheet_lines', function (Blueprint $table) {
            $table->dropColumn('line_key');
        });
    }
};
