<?php

namespace App\Services\Jobs;

use App\Models\JobVehicle;
use App\Models\LrRegister;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the LR register and the vehicle in step.
 *
 * `lr_register` is the source of truth for which LR numbers exist and which
 * truck each one is on. `job_vehicles.lr_no` / `lr_date` are a copy kept so the
 * job page, Transport Record and DSR can read the number without a join. Every
 * change to either side goes through here so the copy cannot drift.
 *
 * One truck carries one live LR.
 */
class LrVehicleLink
{
    /**
     * Why this LR number cannot be put on the vehicle, or null if it can.
     * Used by the vehicle form, so the message is written for a person.
     */
    public function problemWith(string $lrNo, ?JobVehicle $vehicle): ?string
    {
        $lr = LrRegister::where('lr_no', $lrNo)->first();

        if (! $lr) {
            return "LR {$lrNo} is not on the LR register. Add the number to the register first.";
        }

        if ($lr->status === 'cancelled') {
            return "LR {$lrNo} is cancelled and cannot be used.";
        }

        if ($lr->job_vehicle_id && (! $vehicle || $lr->job_vehicle_id !== $vehicle->id)) {
            // A removed vehicle no longer holds anything.
            $holder = JobVehicle::find($lr->job_vehicle_id);

            if ($holder) {
                return "LR {$lrNo} is already attached to vehicle {$holder->vehicle_no}.";
            }
        }

        return null;
    }

    /**
     * Called after a vehicle is saved with the LR number typed on it. Attaches
     * that LR to the vehicle and lets go of any other LR the vehicle held.
     */
    public function syncFromVehicle(JobVehicle $vehicle): void
    {
        DB::transaction(function () use ($vehicle) {
            $lrNo = filled($vehicle->lr_no) ? trim($vehicle->lr_no) : null;

            $this->releaseOthers($vehicle, $lrNo);

            if (! $lrNo) {
                return;
            }

            $lr = LrRegister::where('lr_no', $lrNo)->first();

            if (! $lr) {
                return;
            }

            if ($lr->job_vehicle_id !== $vehicle->id || $lr->job_id !== $vehicle->job_id) {
                $lr->update(['job_vehicle_id' => $vehicle->id, 'job_id' => $vehicle->job_id]);
            }

            // The register holds the authoritative date once the LR is filled in.
            if ($lr->lr_date && ! $vehicle->lr_date?->isSameDay($lr->lr_date)) {
                $vehicle->update(['lr_date' => $lr->lr_date]);
            }
        });
    }

    /**
     * Called after an LR is saved from the LR form. Stamps the number onto the
     * vehicle, and clears it from the vehicle the LR used to be on.
     */
    public function syncFromLr(LrRegister $lr, ?JobVehicle $vehicle, ?int $previousVehicleId, ?string $previousLrNo): void
    {
        DB::transaction(function () use ($lr, $vehicle, $previousVehicleId, $previousLrNo) {
            if ($previousVehicleId && (! $vehicle || $previousVehicleId !== $vehicle->id)) {
                $old = JobVehicle::find($previousVehicleId);

                if ($old && in_array($old->lr_no, array_filter([$lr->lr_no, $previousLrNo]), true)) {
                    $old->update(['lr_no' => null, 'lr_date' => null]);
                }
            }

            if (! $vehicle) {
                return;
            }

            $this->releaseOthers($vehicle, $lr->lr_no);

            if ($vehicle->lr_no !== $lr->lr_no || ! $vehicle->lr_date?->isSameDay($lr->lr_date)) {
                $vehicle->update(['lr_no' => $lr->lr_no, 'lr_date' => $lr->lr_date]);
            }
        });
    }

    /** Detaches an LR from its vehicle and clears the copy on the vehicle. */
    public function release(LrRegister $lr): void
    {
        DB::transaction(function () use ($lr) {
            if ($lr->job_vehicle_id) {
                $vehicle = JobVehicle::find($lr->job_vehicle_id);

                if ($vehicle && $vehicle->lr_no === $lr->lr_no) {
                    $vehicle->update(['lr_no' => null, 'lr_date' => null]);
                }
            }

            $lr->update(['job_vehicle_id' => null, 'job_id' => null]);
        });
    }

    /** One live LR per truck: any other LR on this vehicle is let go. */
    private function releaseOthers(JobVehicle $vehicle, ?string $keepLrNo): void
    {
        LrRegister::where('job_vehicle_id', $vehicle->id)
            ->when($keepLrNo, fn ($q) => $q->where('lr_no', '!=', $keepLrNo))
            ->get()
            ->each(fn (LrRegister $other) => $other->update(['job_vehicle_id' => null, 'job_id' => null]));
    }
}
