<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banks', function (Blueprint $table) {
            $table->string('micr_code', 20)->nullable()->after('ifsc');
        });

        Schema::table('vendors', function (Blueprint $table) {
            $table->string('bank_micr', 20)->nullable()->after('bank_ifsc');
        });
    }

    public function down(): void
    {
        Schema::table('banks', function (Blueprint $table) {
            $table->dropColumn('micr_code');
        });

        Schema::table('vendors', function (Blueprint $table) {
            $table->dropColumn('bank_micr');
        });
    }
};
