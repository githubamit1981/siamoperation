<?php

namespace App\Services\Compliance;

use App\Models\DocumentType;
use App\Models\Job;

/**
 * The certificates a job needs because of where it is going, and whether each is in hand.
 *
 * A requirement comes from the job's own ticks (fumigation, phytosanitary, certificate of origin, pre-ticked from
 * the destination country's rule profile when the job is booked) or straight from that profile (pre-shipment
 * inspection, import licence). A certificate counts as in hand once its document is marked received, sent or
 * acknowledged, or a file of that type is stored on the job. Until then the customs filing is blocked.
 */
class CountryCertificates
{
    /** Document type name for each requirement. */
    public const TYPES = [
        'certificate_of_origin' => 'Certificate of Origin',
        'fumigation' => 'Fumigation Certificate',
        'phyto' => 'Phytosanitary Certificate',
        'preshipment_inspection' => 'Pre-shipment Inspection Certificate',
        'import_licence' => 'Import Licence',
    ];

    /**
     * @return array<int, array{key:string, name:string, received:bool, type_id:?int}>
     */
    public function status(Job $job): array
    {
        $job->loadMissing(['tradeLane.destinationCountry.ruleProfile', 'documentSubmissions', 'documents']);
        $profile = $job->tradeLane?->destinationCountry?->ruleProfile;

        $needed = array_filter([
            'certificate_of_origin' => (bool) $job->coo_required || (bool) $profile?->requires_certificate_of_origin,
            'fumigation' => (bool) $job->fumigation_required || (bool) $profile?->requires_fumigation,
            'phyto' => (bool) $job->phyto_required || (bool) $profile?->requires_phyto,
            'preshipment_inspection' => (bool) $profile?->requires_preshipment_inspection,
            'import_licence' => (bool) $profile?->requires_import_licence,
        ]);

        $rows = [];

        foreach (array_keys($needed) as $key) {
            $type = DocumentType::where('name', self::TYPES[$key])->first();

            // A type that has been deleted from the master cannot be satisfied, so it stays outstanding rather than vanishing.
            $received = $type && (
                $job->documentSubmissions->where('document_type_id', $type->id)->whereIn('state', ['received', 'sent', 'acknowledged'])->isNotEmpty()
                || $job->documents->where('document_type_id', $type->id)->isNotEmpty()
            );

            $rows[] = ['key' => $key, 'name' => self::TYPES[$key], 'received' => (bool) $received, 'type_id' => $type?->id];
        }

        return $rows;
    }

    /** Names of the required certificates not yet in hand. */
    public function missing(Job $job): array
    {
        return collect($this->status($job))->where('received', false)->pluck('name')->values()->all();
    }
}
