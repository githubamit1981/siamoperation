<?php

namespace App\Console\Commands;

use App\Models\JobVehicle;
use App\Models\LrRegister;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Brings vehicles that carry an LR number into line with the LR register.
 *
 * Before the register became the source of truth, a vehicle could hold any
 * typed LR number. This finds those, and with --apply gives each one a register
 * row (status `issued`, no consignment note filled in) attached to its truck
 * and job. It never edits an LR that already has a document behind it.
 */
class ReconcileLrNumbers extends Command
{
    protected $signature = 'lr:reconcile {--apply : Write the changes; without this it only reports}';

    protected $description = 'Report (or fix) vehicles whose LR number has no matching row on the LR register';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $rows = [];
        $conflicts = 0;

        $vehicles = JobVehicle::query()
            ->whereNotNull('lr_no')->where('lr_no', '!=', '')
            ->with('job')
            ->orderBy('id')
            ->get();

        DB::transaction(function () use ($vehicles, $apply, &$rows, &$conflicts) {
            foreach ($vehicles as $vehicle) {
                $lr = LrRegister::where('lr_no', $vehicle->lr_no)->first();

                if (! $lr) {
                    $action = 'add to register + attach';

                    if ($apply) {
                        LrRegister::create([
                            'lr_no' => $vehicle->lr_no,
                            'serial_no' => (int) preg_replace('/\D/', '', $vehicle->lr_no) ?: null,
                            'billing_entity_id' => $vehicle->job?->billing_entity_id,
                            'issued_on' => $vehicle->lr_date,
                            'lr_date' => $vehicle->lr_date,
                            'job_vehicle_id' => $vehicle->id,
                            'job_id' => $vehicle->job_id,
                            'status' => 'issued',
                            'remarks' => 'Back-filled from the vehicle record by lr:reconcile',
                        ]);
                    }
                } elseif ($lr->job_vehicle_id === $vehicle->id) {
                    continue; // already consistent
                } elseif ($lr->job_vehicle_id === null) {
                    $action = 'attach existing register row';

                    if ($apply) {
                        $lr->update(['job_vehicle_id' => $vehicle->id, 'job_id' => $vehicle->job_id]);
                    }
                } else {
                    $action = 'CONFLICT: register has it on another vehicle - resolve by hand';
                    $conflicts++;
                }

                $rows[] = [$vehicle->id, $vehicle->job?->job_no, $vehicle->vehicle_no, $vehicle->lr_no, $action];
            }
        });

        if (! $rows) {
            $this->info('Every vehicle LR number matches the register. Nothing to do.');

            return self::SUCCESS;
        }

        $this->table(['Vehicle', 'Job', 'Vehicle no', 'LR no', $apply ? 'Done' : 'Would do'], $rows);

        if (! $apply) {
            $this->warn('Dry run - nothing was changed. Re-run with --apply to write these.');
        } else {
            $this->info(count($rows) - $conflicts . ' row(s) written.');
        }

        return $conflicts > 0 ? self::FAILURE : self::SUCCESS;
    }
}
