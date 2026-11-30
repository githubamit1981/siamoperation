<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A customer can send a renewed company (KYC) document from the portal (GST, PAN, IEC certificate…): an upload with no
 * shipment, and the date it runs out. Staff review it like any other; accepted, it is filed on the customer's record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_uploads', function (Blueprint $table) {
            $table->foreignId('job_id')->nullable()->change();
            $table->date('expires_on')->nullable()->after('size_bytes');
        });
    }

    public function down(): void
    {
        Schema::table('customer_uploads', function (Blueprint $table) {
            $table->dropColumn('expires_on');
        });
    }
};
