<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Bank extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'banks';

    protected $fillable = [
        'name',
        'branch',
        'ifsc',
        'micr_code',
        'swift',
        'account_number',
        'account_name',
        'is_active',
        'is_default',
    ];

    protected static function booted(): void
    {
        // Only one account is the default at a time: it is the one printed on invoices and bills.
        static::saved(function (self $bank) {
            if ($bank->is_default) {
                static::where('id', '!=', $bank->id)->where('is_default', true)->update(['is_default' => false]);
            }
        });
    }

    /** The default account, printed on invoices and bills unless a company entity names its own bank. */
    public static function default(): ?self
    {
        return static::where('is_default', true)->where('is_active', true)->first();
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }
}
