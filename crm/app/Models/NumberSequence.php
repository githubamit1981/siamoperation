<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class NumberSequence extends Model
{
    protected $fillable = [
        'document_type', 'billing_entity_id', 'financial_year_id', 'operation_type',
        'prefix', 'segment', 'next_number', 'padding', 'format',
    ];

    public function billingEntity(): BelongsTo
    {
        return $this->belongsTo(BillingEntity::class);
    }

    public function financialYear(): BelongsTo
    {
        return $this->belongsTo(FinancialYear::class);
    }

    /**
     * Reserve the next number for a sequence and render it.
     *
     * The row is locked for update so two users creating a job at the same
     * moment cannot take the same number, which is what keeps the series
     * gapless and non-repeating.
     */
    public static function nextFor(
        string $documentType,
        ?int $billingEntityId = null,
        ?int $financialYearId = null,
        ?string $operationType = null,
        array $defaults = []
    ): string {
        return DB::transaction(function () use (
            $documentType, $billingEntityId, $financialYearId, $operationType, $defaults
        ) {
            $sequence = static::query()
                ->where('document_type', $documentType)
                ->where('billing_entity_id', $billingEntityId)
                ->where('financial_year_id', $financialYearId)
                ->where('operation_type', $operationType)
                // A format that prints {SEGMENT} keeps one counter per segment, so
                // export, import and domestic jobs each number from 1. Formats
                // without it (quotations, invoices) stay on a single counter.
                ->when(
                    str_contains($defaults['format'] ?? '', '{SEGMENT}') && isset($defaults['segment']),
                    fn ($q) => $q->where('segment', $defaults['segment'])
                )
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = static::create(array_merge([
                    'document_type' => $documentType,
                    'billing_entity_id' => $billingEntityId,
                    'financial_year_id' => $financialYearId,
                    'operation_type' => $operationType,
                    'next_number' => 1,
                ], $defaults));
            }

            $number = $sequence->next_number;
            $sequence->increment('next_number');

            return $sequence->render($number);
        });
    }

    public function render(int $number): string
    {
        $seq = $this->padding > 0
            ? str_pad((string) $number, $this->padding, '0', STR_PAD_LEFT)
            : (string) $number;

        return str_replace(
            ['{PREFIX}', '{SEGMENT}', '{FY}', '{FYC}', '{SEQ}'],
            [
                $this->prefix ?? '',
                $this->segment ?? '',
                $this->financialYear?->short_label ?? '',
                // The year without its separator: 26-27 prints as 2627.
                preg_replace('/\D/', '', $this->financialYear?->short_label ?? ''),
                $seq,
            ],
            $this->format
        );
    }
}
