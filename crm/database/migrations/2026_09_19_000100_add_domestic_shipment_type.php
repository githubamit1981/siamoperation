<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A third shipment type: a consignment that stays inside India (no border,
 * customs or shipping/entry bill). Jobs and quotations carry a concrete type;
 * milestone templates, checklists and trade lanes may also be `both`.
 */
return new class extends Migration
{
    /** table => value the column defaults to */
    private array $tables = [
        'jobs' => 'export',
        'quotations' => 'export',
        'milestone_templates' => 'both',
        'document_checklist_templates' => 'both',
        'trade_lanes' => 'both',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table => $default) {
            $values = in_array($table, ['jobs', 'quotations'], true)
                ? ['export', 'import', 'domestic']
                : ['export', 'import', 'both', 'domestic'];

            Schema::table($table, function (Blueprint $t) use ($values, $default) {
                $t->enum('shipment_type', $values)->default($default)->change();
            });
        }
    }

    public function down(): void
    {
        // Rows already marked domestic have no old equivalent; they fall back to
        // the column's original default so the narrower enum can be restored.
        foreach ($this->tables as $table => $default) {
            DB::table($table)->where('shipment_type', 'domestic')->update(['shipment_type' => $default]);

            $values = in_array($table, ['jobs', 'quotations'], true)
                ? ['export', 'import']
                : ['export', 'import', 'both'];

            Schema::table($table, function (Blueprint $t) use ($values, $default) {
                $t->enum('shipment_type', $values)->default($default)->change();
            });
        }
    }
};
