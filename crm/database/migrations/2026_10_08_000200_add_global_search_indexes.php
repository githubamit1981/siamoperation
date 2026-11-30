<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The header search looks these up from their first characters; an index keeps that fast on a large database. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lr_register', fn (Blueprint $table) => $table->index('eway_bill_no'));
        Schema::table('vendor_bills', fn (Blueprint $table) => $table->index('bill_no'));
        Schema::table('customers', fn (Blueprint $table) => $table->index('gstin'));
    }

    public function down(): void
    {
        Schema::table('lr_register', fn (Blueprint $table) => $table->dropIndex(['eway_bill_no']));
        Schema::table('vendor_bills', fn (Blueprint $table) => $table->dropIndex(['bill_no']));
        Schema::table('customers', fn (Blueprint $table) => $table->dropIndex(['gstin']));
    }
};
