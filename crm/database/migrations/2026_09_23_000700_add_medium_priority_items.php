<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dangerous goods and reefer cargo need special handling and special wording on the documents.
        Schema::table('jobs', function (Blueprint $table) {
            $table->boolean('is_dangerous')->default(false)->after('coo_required');
            $table->string('imo_class', 10)->nullable()->after('is_dangerous');
            $table->string('un_number', 10)->nullable()->after('imo_class');
            $table->boolean('is_reefer')->default(false)->after('un_number');
            $table->decimal('reefer_temp_c', 5, 1)->nullable()->after('is_reefer');
        });

        // Marine cargo insurance: one row per policy covering a job.
        Schema::create('cargo_insurances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('jobs')->cascadeOnDelete();
            $table->string('insurer', 191);
            $table->string('policy_no', 80);
            $table->string('clauses', 191)->nullable();           // e.g. Institute Cargo Clauses (A)
            $table->decimal('sum_insured', 18, 2);
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->decimal('premium', 18, 2)->nullable();
            $table->date('covered_from')->nullable();
            $table->date('covered_to')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('job_id');
        });

        // Duty-exemption licences (Advance Authorisation, EPCG): what may be imported duty-free and what must be exported in return.
        Schema::create('licences', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->string('licence_no', 60)->unique();
            $table->foreignId('customer_id')->constrained('customers');
            $table->date('issued_on')->nullable();
            $table->date('valid_to')->nullable();
            $table->decimal('import_limit_inr', 18, 2)->nullable();
            $table->decimal('export_obligation_inr', 18, 2)->nullable();
            $table->boolean('is_closed')->default(false);         // the obligation has been discharged
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('valid_to');
        });

        Schema::table('jobs', function (Blueprint $table) {
            $table->foreignId('licence_id')->nullable()->after('parent_job_id')->constrained('licences')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('licence_id');
        });

        Schema::dropIfExists('licences');
        Schema::dropIfExists('cargo_insurances');

        Schema::table('jobs', function (Blueprint $table) {
            $table->dropColumn(['is_dangerous', 'imo_class', 'un_number', 'is_reefer', 'reefer_temp_c']);
        });
    }
};
