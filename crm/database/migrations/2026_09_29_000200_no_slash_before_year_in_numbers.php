<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every numbering rule prints the year straight after the prefix, without a slash or a dash:
 * QT/26-27/0002 becomes QT2627/0002 and SLTR/26-27/001 becomes SLTR2627/001, like the job numbers.
 * Numbers already issued keep their old form; only the next ones change.
 */
return new class extends Migration
{
    private const OLD = '{PREFIX}/{FY}/{SEQ}';

    private const NEW = '{PREFIX}{FYC}/{SEQ}';

    public function up(): void
    {
        DB::table('number_sequences')->where('format', self::OLD)->update(['format' => self::NEW, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('number_sequences')->where('format', self::NEW)->update(['format' => self::OLD, 'updated_at' => now()]);
    }
};
