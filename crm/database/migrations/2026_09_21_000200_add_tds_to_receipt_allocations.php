<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A customer usually pays an invoice net of the tax it deducted at source. The deduction settles that much of the
        // invoice but is not money received, and it is claimed back from the tax department, so it is kept apart.
        Schema::table('receipt_allocations', function (Blueprint $table) {
            $table->decimal('tds_amount', 18, 4)->default(0)->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('receipt_allocations', function (Blueprint $table) {
            $table->dropColumn('tds_amount');
        });
    }
};
