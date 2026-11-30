<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who received the vehicle, when, and in what state: the data around the signed Receiving Challan.
        Schema::table('job_vehicles', function (Blueprint $table) {
            $table->string('pod_received_by')->nullable();
            $table->dateTime('pod_received_at')->nullable();
            $table->enum('pod_condition', ['ok', 'shortage', 'damage'])->nullable();
            $table->text('pod_note')->nullable();
            $table->foreignId('pod_recorded_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('job_vehicles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pod_recorded_by');
            $table->dropColumn(['pod_received_by', 'pod_received_at', 'pod_condition', 'pod_note']);
        });
    }
};
