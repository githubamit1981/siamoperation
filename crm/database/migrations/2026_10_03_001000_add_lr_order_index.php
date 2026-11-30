<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The LR register's own order (newest LR date, then serial), so its first page is read from the index, not sorted. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lr_register', fn (Blueprint $table) => $table->index(['lr_date', 'serial_no', 'id']));
    }

    public function down(): void
    {
        Schema::table('lr_register', fn (Blueprint $table) => $table->dropIndex(['lr_date', 'serial_no', 'id']));
    }
};
