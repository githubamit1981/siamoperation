<?php

namespace App\Support;

/**
 * What one "unit" of a job is called, by mode. A road job moves vehicles, a sea job containers, an air job consignments
 * (ULDs or piece groups on a flight) and a rail job wagons. They are all the same record underneath (milestones, status,
 * detention, proof of delivery), so only the words and the extra fields change.
 */
class UnitLabels
{
    private const LABELS = [
        'road' => ['noun' => 'vehicle', 'plural' => 'vehicles', 'number' => 'Vehicle number', 'size' => 'Vehicle size', 'ref' => null, 'icon' => 'truck', 'seal' => false],
        'sea' => ['noun' => 'container', 'plural' => 'containers', 'number' => 'Container number (for example MSKU1234567)', 'size' => 'Size and type (20GP, 40HC ...)', 'ref' => 'Booking / bill of lading no', 'icon' => 'box-seam', 'seal' => true],
        'air' => ['noun' => 'consignment', 'plural' => 'consignments', 'number' => 'ULD / pallet / piece-group number', 'size' => 'ULD type or chargeable weight', 'ref' => 'Flight number', 'icon' => 'airplane', 'seal' => true],
        'rail' => ['noun' => 'wagon', 'plural' => 'wagons', 'number' => 'Wagon number', 'size' => 'Wagon type', 'ref' => 'Rake / railway receipt no', 'icon' => 'train-front', 'seal' => true],
    ];

    /** @return array{noun: string, plural: string, number: string, size: string, ref: ?string, icon: string, seal: bool} */
    public static function for(?string $operationType): array
    {
        return self::LABELS[$operationType ?? 'road'] ?? self::LABELS['road'];
    }

    /** "Container", "Vehicles" and so on, capitalised for headings. */
    public static function title(?string $operationType, bool $plural = false): string
    {
        $labels = self::for($operationType);

        return ucfirst($plural ? $labels['plural'] : $labels['noun']);
    }
}
