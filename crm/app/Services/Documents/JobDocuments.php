<?php

namespace App\Services\Documents;

use App\Models\Job;

/**
 * The shipping documents that can be printed from a job, and which of them make sense for it. Each is filled from what the
 * job already holds (parties, ports, vessel or flight, units, cargo), so nothing is typed twice. They are printable drafts
 * for the forwarder's own use and for sending to a carrier or agent; a carrier's own bill of lading or airway bill remains
 * the legal document.
 */
class JobDocuments
{
    /** key => [label, modes it applies to (null = every mode), shipment types it applies to] */
    public const DOCUMENTS = [
        'packing-list' => ['Packing list', null, ['export', 'import', 'domestic']],
        'shipping-instruction' => ['Shipping instruction', ['sea', 'air', 'rail'], ['export']],
        'cargo-declaration' => ['Cargo declaration', null, ['export', 'import']],
        'delivery-order' => ['Delivery order', null, ['import']],
        'bl-draft' => ['Bill of lading (draft)', ['sea'], ['export', 'import']],
        'awb-draft' => ['Airway bill (draft)', ['air'], ['export', 'import']],
    ];

    /** @return array<string, string> key => label, only for documents that suit this job */
    public function available(Job $job): array
    {
        $out = [];

        foreach (self::DOCUMENTS as $key => [$label, $modes, $types]) {
            if (($modes === null || in_array($job->operation_type, $modes, true)) && in_array($job->shipment_type, $types, true)) {
                $out[$key] = $label;
            }
        }

        return $out;
    }

    public function isAvailable(Job $job, string $key): bool
    {
        return array_key_exists($key, $this->available($job));
    }

    /** Whether the freight is normally prepaid by the shipper under this incoterm (sellers who arrange the carriage). */
    public function freightTerms(Job $job): string
    {
        return in_array($job->incoterm?->code, ['CFR', 'CIF', 'CPT', 'CIP', 'DAP', 'DPU', 'DDP'], true) ? 'Freight prepaid' : 'Freight collect';
    }
}
