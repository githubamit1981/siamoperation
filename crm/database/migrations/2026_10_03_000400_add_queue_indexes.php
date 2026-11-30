<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the counts shown on every page (the bell) and the dashboard: expenses waiting for approval, and open
 * invoices by due date. Without them each count reads every row, which on millions of rows takes seconds.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_entries', fn (Blueprint $table) => $table->index('status'));
        Schema::table('invoices', fn (Blueprint $table) => $table->index(['status', 'due_date']));
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropIndex(['status', 'due_date']));
        Schema::table('expense_entries', fn (Blueprint $table) => $table->dropIndex(['status']));
    }
};
