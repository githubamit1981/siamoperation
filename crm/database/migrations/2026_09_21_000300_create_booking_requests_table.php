<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A customer's request for a movement, made from the portal. Staff turn it into a job or decline it with a reason.
        Schema::create('booking_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('operation_type', 20)->default('road');
            $table->enum('shipment_type', ['export', 'import', 'domestic'])->default('export');
            $table->string('loading_point');
            $table->string('delivery_point');
            $table->string('cargo_description');
            $table->decimal('weight', 12, 3)->nullable();
            $table->string('weight_type', 10)->default('MTS');
            $table->unsignedSmallInteger('vehicles_needed')->default(1);
            $table->date('ready_on')->nullable();
            $table->string('contact_name')->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->text('notes')->nullable();
            $table->enum('status', ['new', 'converted', 'declined'])->default('new');
            $table->text('response_note')->nullable();
            $table->foreignId('job_id')->nullable()->constrained('jobs')->nullOnDelete();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_requests');
    }
};
