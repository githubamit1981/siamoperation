<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Parties that carry a compliance flag but, unlike countries, never recorded when or by whom it was set. */
    private const FLAGGED = ['customers', 'consignees', 'vendors', 'agents'];

    public function up(): void
    {
        foreach (self::FLAGGED as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->date('sanction_effective_from')->nullable();
                $t->foreignId('sanction_set_by')->nullable()->constrained('users')->nullOnDelete();

                if (! Schema::hasColumn($table, 'sanction_note')) {
                    $t->text('sanction_note')->nullable();
                }
            });
        }

        // The ITC-HS export/import policy list, kept apart from the cargo master so one HS entry
        // covers every cargo that falls under it.
        Schema::create('itc_hs_codes', function (Blueprint $table) {
            $table->id();
            $table->string('hs_code', 12)->unique();          // 2, 4, 6 or 8 digits; a shorter code covers everything beneath it
            $table->string('description');
            $table->enum('policy', ['free', 'restricted', 'prohibited', 'stc'])->default('restricted');
            $table->string('authority', 120)->nullable();     // e.g. DGFT, or the licensing body
            $table->text('policy_note')->nullable();
            $table->date('effective_from')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('itc_hs_codes');

        foreach (self::FLAGGED as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropConstrainedForeignId('sanction_set_by');
                $t->dropColumn('sanction_effective_from');
            });
        }
    }
};
