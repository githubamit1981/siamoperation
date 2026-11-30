<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The status report a customer receives: daily, or weekly on a chosen day, to the main address and up to four more.
 * Set by staff on the customer record or by the customer on their portal profile. Existing subscribers stay daily.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('dsr_frequency', 10)->default('daily')->after('dsr_email');
            $table->unsignedTinyInteger('dsr_weekday')->default(1)->after('dsr_frequency'); // ISO: 1 = Monday … 7 = Sunday
            $table->string('dsr_recipients', 500)->nullable()->after('dsr_weekday');       // further addresses, comma separated
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['dsr_frequency', 'dsr_weekday', 'dsr_recipients']);
        });
    }
};
