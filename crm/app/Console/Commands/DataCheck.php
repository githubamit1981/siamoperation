<?php

namespace App\Console\Commands;

use App\Models\BillingEntity;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\FinancialYear;
use App\Models\Vendor;
use App\Support\TaxIds;
use Illuminate\Console\Command;

/**
 * A readiness check on the live data: the things that make an invoice wrong or a job impossible if left as they are.
 * It only reads. Run it before go-live and after each data load; a non-zero exit means something needs attention.
 */
class DataCheck extends Command
{
    protected $signature = 'siam:data-check';

    protected $description = 'Report data that is missing or malformed and would spoil invoices or bookings';

    public function handle(): int
    {
        $problems = [];

        $problems[] = $this->section('Company entities', BillingEntity::where('is_active', true)->get()->flatMap(function ($e) {
            return array_filter([
                ! $e->gstin ? "{$e->name}: no GSTIN" : (! TaxIds::isGstin($e->gstin) ? "{$e->name}: GSTIN {$e->gstin} is not valid (check it against the registration certificate)" : null),
                $e->pan && ! TaxIds::isPan($e->pan) ? "{$e->name}: PAN {$e->pan} is not valid" : null,
                ! $e->invoiceBank() ? "{$e->name}: no bank account for invoices (mark one bank as the default account, or choose one for this company)" : null,
                ! $e->address ? "{$e->name}: no registered address" : null,
            ]);
        })->all());

        $problems[] = $this->section('Customers', Customer::where('is_active', true)->get()->flatMap(fn ($c) => array_filter([
            $c->gstin && ! TaxIds::isGstin($c->gstin) ? "{$c->name}: GSTIN {$c->gstin} is not valid" : null,
            $c->pan && ! TaxIds::isPan($c->pan) ? "{$c->name}: PAN {$c->pan} is not valid" : null,
            ! $c->gstin && ! $c->pan ? "{$c->name}: no GSTIN or PAN (treated as an unregistered recipient on invoices)" : null,
            (float) $c->credit_limit <= 0 && $c->credit_days > 0 ? "{$c->name}: credit days set but no credit limit" : null,
        ]))->all());

        $problems[] = $this->section('Vendors', Vendor::where('is_active', true)->get()->flatMap(fn ($v) => array_filter([
            $v->gstin && ! TaxIds::isGstin($v->gstin) ? "{$v->name}: GSTIN {$v->gstin} is not valid" : null,
            $v->pan && ! TaxIds::isPan($v->pan) ? "{$v->name}: PAN {$v->pan} is not valid" : null,
        ]))->all());

        $year = FinancialYear::where('is_current', true)->first();
        $problems[] = $this->section('Financial year', array_filter([
            ! $year ? 'No financial year is marked current' : null,
            $year && ! now()->between($year->starts_on, $year->ends_on->endOfDay()) ? "The current year ({$year->label}) does not include today: add the new year and make it current" : null,
        ]));

        $problems[] = $this->section('Exchange rates', array_filter([
            ExchangeRate::count() === 0 ? 'No exchange rates have been entered (only matters for foreign-currency jobs)' : null,
        ]));

        $total = 0;

        foreach (array_filter($problems) as [$title, $list]) {
            $this->line("\n<fg=yellow>{$title}</>");
            foreach ($list as $line) {
                $this->line("  - {$line}");
            }
            $total += count($list);
        }

        if ($total === 0) {
            $this->info('No problems found.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->error("{$total} thing(s) need attention.");

        return self::FAILURE;
    }

    private function section(string $title, array $list): ?array
    {
        return $list === [] ? null : [$title, array_values($list)];
    }
}
