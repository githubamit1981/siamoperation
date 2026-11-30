<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per uploaded workbook, with what happened to each of its rows.
        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->string('master', 60);
            $table->string('file_name');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('check_only')->default(false);
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->unsignedInteger('failed_rows')->default(0);
            $table->json('errors')->nullable();      // [{row, messages[]}]
            $table->json('notes')->nullable();       // unrecognised columns and similar warnings
            $table->timestamps();
            $table->index(['master', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
    }
};
