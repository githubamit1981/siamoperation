<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the job was expected to cost, by charge head, recorded up front so the actuals can be judged against it.
        Schema::create('job_cost_estimates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('charge_head_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('amount_inr', 18, 4);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('job_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_cost_estimates');
    }
};
