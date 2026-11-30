<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One bank account is the default: it is the account printed on invoices and bills. A company entity may still name a
 * different bank of its own; otherwise it follows the default.
 *
 * To keep every bill printing exactly as before, the bank the company entities already use becomes the default, and
 * those entities are set to follow it (their own choice is cleared only where it was that same bank).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banks', function (Blueprint $table) {
            $table->boolean('is_default')->default(false)->after('is_active');
        });

        $used = DB::table('billing_entities')->whereNull('deleted_at')->whereNotNull('bank_id')
            ->select('bank_id', DB::raw('COUNT(*) AS n'))->groupBy('bank_id')->orderByDesc('n')->value('bank_id');
        $default = $used ?? DB::table('banks')->whereNull('deleted_at')->where('is_active', true)->orderBy('id')->value('id');

        if ($default) {
            DB::table('banks')->where('id', $default)->update(['is_default' => true]);
            DB::table('billing_entities')->where('bank_id', $default)->update(['bank_id' => null]);
        }
    }

    public function down(): void
    {
        // Entities that followed the default get it back as their own bank, so bills still print it.
        $default = DB::table('banks')->where('is_default', true)->value('id');

        if ($default) {
            DB::table('billing_entities')->whereNull('bank_id')->update(['bank_id' => $default]);
        }

        Schema::table('banks', function (Blueprint $table) {
            $table->dropColumn('is_default');
        });
    }
};
