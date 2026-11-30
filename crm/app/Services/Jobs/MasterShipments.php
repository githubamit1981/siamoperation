<?php

namespace App\Services\Jobs;

use App\Models\Job;
use App\Models\MasterShipment;
use RuntimeException;

/** Putting house jobs under a master shipment and passing the master's carrier, vessel and dates down to them. */
class MasterShipments
{
    /** Master field => the job field it feeds. A blank master field never wipes what a job already has. */
    private const FLOW = [
        'master_no' => 'mawb_no', 'carrier_name' => 'carrier_name', 'vessel_name' => 'vessel_name', 'voyage_no' => 'voyage_no',
        'port_of_loading_id' => 'port_of_loading_id', 'port_of_discharge_id' => 'port_of_discharge_id',
        'etd' => 'etd', 'eta' => 'eta', 'cut_off_on' => 'cut_off_on',
    ];

    public function attach(MasterShipment $master, Job $job): void
    {
        if ($job->operation_type !== $master->mode) {
            throw new RuntimeException("This is a {$master->mode} master; {$job->job_no} is a {$job->operation_type} job.");
        }

        if ($job->master_shipment_id === $master->id) {
            throw new RuntimeException("{$job->job_no} is already under this master.");
        }

        if ($job->master_shipment_id) {
            throw new RuntimeException("{$job->job_no} is already under another master. Take it off that one first.");
        }

        // A master is one physical movement: its house shipments all go the same way, between the same ports.
        $direction = $master->jobs()->value('shipment_type');

        if ($direction && $direction !== $job->shipment_type) {
            throw new RuntimeException("This master carries {$direction}s; {$job->job_no} is an {$job->shipment_type}.");
        }

        foreach (['port_of_loading_id' => 'port of loading', 'port_of_discharge_id' => 'port of discharge'] as $field => $label) {
            if ($master->{$field} && $job->{$field} && $master->{$field} !== $job->{$field}) {
                throw new RuntimeException("The {$label} on {$job->job_no} is not the master's. Correct one of them first: the master would overwrite it.");
            }
        }

        $job->master_shipment_id = $master->id;
        $this->pass($master, $job);
        $job->save();
    }

    /** The job keeps what it was given; only the link is removed. */
    public function detach(Job $job): void
    {
        $job->update(['master_shipment_id' => null]);
    }

    public function syncJobs(MasterShipment $master): int
    {
        $jobs = $master->jobs()->get();

        foreach ($jobs as $job) {
            $this->pass($master, $job);
            $job->save();
        }

        return $jobs->count();
    }

    /** @return array{houses: int, packages: int, weight: float, volume: float} */
    public function totals(MasterShipment $master): array
    {
        $jobs = $master->jobs;

        return [
            'houses' => $jobs->count(),
            'packages' => (int) $jobs->sum('no_of_packages'),
            'weight' => round((float) $jobs->sum('gross_weight'), 3),
            'volume' => round((float) $jobs->sum('volume'), 3),
        ];
    }

    private function pass(MasterShipment $master, Job $job): void
    {
        foreach (self::FLOW as $from => $to) {
            if (filled($master->{$from})) {
                $job->{$to} = $master->{$from};
            }
        }
    }
}
