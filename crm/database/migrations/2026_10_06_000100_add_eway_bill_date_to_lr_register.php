<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The date the e-way bill was generated, beside its number and its validity. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lr_register', fn (Blueprint $table) => $table->date('eway_bill_date')->nullable()->after('eway_bill_no'));
    }

    public function down(): void
    {
        Schema::table('lr_register', fn (Blueprint $table) => $table->dropColumn('eway_bill_date'));
    }
};
