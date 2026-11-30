<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Job numbers now carry the mode as well as the direction: SLRE2627/0001 (road export),
 * SLSI2627/0001 (sea import), SLRAILE2627/0001 (rail export), SLAI2627/0001 (air import).
 * The old per-direction series (SL/EXP/26-27/1) are retired; jobs already numbered keep their numbers.
 */
return new class extends Migration
{
    private const MODES = ['road' => 'R', 'sea' => 'S', 'rail' => 'RAIL', 'air' => 'A'];

    private const OLD_SEGMENTS = ['EXP', 'IMP', 'DOM'];

    public function up(): void
    {
        DB::transaction(function () {
            DB::table('number_sequences')->where('document_type', 'job')->whereIn('segment', self::OLD_SEGMENTS)->delete();

            $fyId = DB::table('financial_years')->where('is_current', true)->value('id');
            if (! $fyId) {
                return;
            }

            foreach (DB::table('billing_entities')->whereNull('deleted_at')->get(['id', 'short_code']) as $entity) {
                foreach (self::MODES as $modeCode) {
                    foreach (['E', 'I'] as $directionCode) {
                        $segment = $modeCode . $directionCode;
                        $exists = DB::table('number_sequences')->where('document_type', 'job')->where('billing_entity_id', $entity->id)
                            ->where('financial_year_id', $fyId)->whereNull('operation_type')->where('segment', $segment)->exists();

                        if (! $exists) {
                            DB::table('number_sequences')->insert([
                                'document_type' => 'job',
                                'billing_entity_id' => $entity->id,
                                'financial_year_id' => $fyId,
                                'operation_type' => null,
                                'prefix' => $entity->short_code === 'SI' ? 'SI' : 'SL',
                                'segment' => $segment,
                                'next_number' => 1,
                                'padding' => 4,
                                'format' => '{PREFIX}{SEGMENT}{FYC}/{SEQ}',
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    }
                }
            }
        });
    }

    /** Puts the per-direction series back, continuing after the highest number already issued in each. */
    public function down(): void
    {
        DB::transaction(function () {
            DB::table('number_sequences')->where('document_type', 'job')->where('format', '{PREFIX}{SEGMENT}{FYC}/{SEQ}')->delete();

            $fy = DB::table('financial_years')->where('is_current', true)->first(['id', 'short_label']);
            if (! $fy) {
                return;
            }

            foreach (DB::table('billing_entities')->whereNull('deleted_at')->get(['id', 'short_code']) as $entity) {
                $prefix = $entity->short_code === 'SI' ? 'SI' : 'SL';

                foreach (self::OLD_SEGMENTS as $segment) {
                    $stem = "{$prefix}/{$segment}/{$fy->short_label}/";
                    $highest = DB::table('jobs')->where('job_no', 'like', $stem . '%')->pluck('job_no')
                        ->map(fn ($no) => (int) substr($no, strlen($stem)))->max() ?? 0;

                    DB::table('number_sequences')->insert([
                        'document_type' => 'job', 'billing_entity_id' => $entity->id, 'financial_year_id' => $fy->id,
                        'operation_type' => null, 'prefix' => $prefix, 'segment' => $segment, 'next_number' => $highest + 1,
                        'padding' => 0, 'format' => '{PREFIX}/{SEGMENT}/{FY}/{SEQ}', 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        });
    }
};
