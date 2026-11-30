<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('database_backup_runs', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['manual', 'scheduled'])->default('manual');
            $table->enum('status', ['running', 'success', 'failed'])->default('running');
            $table->string('file_name')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->unsignedInteger('files_included')->default(0);
            $table->unsignedInteger('tables_count')->nullable();
            $table->unsignedBigInteger('rows_count')->nullable();
            // Exact row count per table when the backup was taken; a restore is checked against it.
            $table->json('table_counts')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->text('error')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->timestamp('verified_at')->nullable();
            $table->boolean('verify_ok')->nullable();
            $table->text('verify_note')->nullable();

            $table->timestamp('file_deleted_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'finished_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('database_backup_runs');
    }
};
