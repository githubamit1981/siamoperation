<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An exporter must bring the sale proceeds home within the RBI time limit from the shipping bill (270 days is the usual limit).
        // One record per export job tracks the money due, the receipts against it and the export incentives claimed on the same shipment.
        Schema::create('export_realisations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->unique()->constrained('jobs')->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('invoice_value', 18, 4);
            $table->date('due_on');
            $table->string('bank_name', 191)->nullable();
            $table->string('ad_code', 30)->nullable();
            $table->string('brc_no', 60)->nullable();
            $table->date('brc_date')->nullable();
            $table->decimal('drawback_amount', 18, 4)->nullable();
            $table->date('drawback_received_on')->nullable();
            $table->decimal('rodtep_amount', 18, 4)->nullable();
            $table->date('rodtep_received_on')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('due_on');
        });

        Schema::create('export_realisation_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('export_realisation_id')->constrained('export_realisations')->cascadeOnDelete();
            $table->date('received_on');
            $table->decimal('amount', 18, 4);
            $table->decimal('exchange_rate', 18, 6)->default(1);
            $table->decimal('amount_inr', 18, 4);
            $table->string('reference', 100)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('export_realisation_receipts');
        Schema::dropIfExists('export_realisations');
    }
};
