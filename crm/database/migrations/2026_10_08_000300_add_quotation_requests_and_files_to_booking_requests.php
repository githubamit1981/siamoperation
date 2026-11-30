<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * From the portal a customer can now ask for a quotation as well as a booking (same request, its own kind and the volume
 * they expect), and attach documents to either. A quotation request is answered with a quotation, linked back to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_requests', function (Blueprint $table) {
            $table->string('kind', 10)->default('booking')->after('requested_by');
            $table->string('expected_volume', 191)->nullable()->after('vehicles_needed');
            $table->foreignId('quotation_id')->nullable()->after('job_id')->constrained('quotations')->nullOnDelete();
        });

        Schema::create('booking_request_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_request_id')->constrained('booking_requests')->cascadeOnDelete();
            $table->string('file_path');
            $table->string('original_name');
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_request_files');
        Schema::table('booking_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quotation_id');
            $table->dropColumn(['kind', 'expected_volume']);
        });
    }
};
