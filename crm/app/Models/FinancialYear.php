<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FinancialYear extends Model
{
    use HasFactory;

    protected $table = 'financial_years';

    protected $fillable = [
        'label',
        'short_label',
        'starts_on',
        'ends_on',
        'is_current',
        'is_closed',
    ];

    protected static function booted(): void
    {
        // Only one year is current at a time: it is the one new jobs, quotations and invoices are numbered in.
        static::saved(function (self $year) {
            if ($year->is_current) {
                static::where('id', '!=', $year->id)->where('is_current', true)->update(['is_current' => false]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_current' => 'boolean',
            'is_closed' => 'boolean',
        ];
    }
}
