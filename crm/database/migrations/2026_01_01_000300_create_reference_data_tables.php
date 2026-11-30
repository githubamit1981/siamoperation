<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ISO-4217
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 3)->unique();
            $table->string('numeric_code', 3)->nullable();
            $table->string('name');
            $table->string('symbol', 10)->nullable();
            $table->unsignedTinyInteger('decimal_places')->default(2);
            $table->boolean('is_base')->default(false);
            $table->boolean('is_active')->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->index('is_active');
        });

        // ISO-3166
        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('iso2', 2)->unique();
            $table->string('iso3', 3)->unique();
            $table->string('name');
            $table->string('official_name')->nullable();
            $table->string('region', 60)->nullable();
            $table->string('subregion', 60)->nullable();
            $table->string('dial_code', 10)->nullable();
            $table->foreignId('default_currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            // Compliance posture, staff maintained (F-CMP-04 / D-3).
            $table->enum('sanction_status', ['clear', 'restricted', 'blocked'])->default('clear');
            $table->text('sanction_note')->nullable();
            $table->date('sanction_effective_from')->nullable();
            $table->foreignId('sanction_set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['is_active', 'name']);
        });

        Schema::create('country_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained()->cascadeOnDelete();
            $table->string('code', 10)->nullable();
            $table->string('name');
            // GST state code for India (place-of-supply determination).
            $table->string('gst_state_code', 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['country_id', 'name']);
        });

        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_currency_id')->constrained('currencies')->cascadeOnDelete();
            $table->foreignId('to_currency_id')->constrained('currencies')->cascadeOnDelete();
            $table->decimal('rate', 18, 6);
            $table->date('effective_date');
            $table->string('source', 40)->default('manual');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['from_currency_id', 'to_currency_id', 'effective_date'], 'fx_unique');
            $table->index('effective_date');
        });

        // UN/LOCODE style: sea ports, airports, ICD/CFS, rail terminals, land border posts.
        Schema::create('ports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained()->cascadeOnDelete();
            $table->foreignId('country_state_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 12)->nullable();
            $table->string('iata_code', 3)->nullable();
            $table->string('name');
            $table->enum('type', ['seaport', 'airport', 'icd', 'cfs', 'rail_terminal', 'land_border', 'parking_yard', 'other'])
                ->default('other');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['country_id', 'type']);
            $table->index('name');
        });

        // Loading / delivery / transhipment points layered over the port reference set.
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('country_state_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('port_id')->nullable()->constrained()->nullOnDelete();
            $table->text('address')->nullable();
            $table->string('city', 120)->nullable();
            $table->string('pincode', 20)->nullable();
            $table->boolean('is_loading_point')->default(false);
            $table->boolean('is_delivery_point')->default(false);
            $table->boolean('is_transhipment_point')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index('name');
        });

        Schema::create('incoterms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 3)->unique();
            $table->string('name');
            $table->string('description')->nullable();
            // Which side carries freight / insurance / clearance by default.
            $table->json('cost_responsibility')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('banks', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('branch')->nullable();
            $table->string('ifsc', 20)->nullable();
            $table->string('swift', 20)->nullable();
            $table->string('account_number', 40)->nullable();
            $table->string('account_name')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('document_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('code', 40)->nullable();
            $table->string('category', 60)->nullable();
            $table->boolean('has_expiry')->default(false);
            $table->boolean('is_generatable')->default(false);
            // Part of the SOP Part 3 five-document billing gate (F-EXP-07).
            $table->boolean('required_for_billing')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_types');
        Schema::dropIfExists('banks');
        Schema::dropIfExists('incoterms');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('ports');
        Schema::dropIfExists('exchange_rates');
        Schema::dropIfExists('country_states');
        Schema::dropIfExists('countries');
        Schema::dropIfExists('currencies');
    }
};
