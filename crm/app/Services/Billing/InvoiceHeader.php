<?php

namespace App\Services\Billing;

use App\Models\Job;
use App\Models\LrRegister;

/**
 * The header details printed on a bill (reference, dispatch, vessel or vehicle, terms of delivery ...), filled from the
 * job so the user only corrects them, and the job's container list that can go under a line ("FCIU5866338 20'GP LG01050912").
 */
class InvoiceHeader
{
    /** @return array<string, string|null> keyed as Invoice::HEADER_FIELDS */
    public function defaultsFor(Job $job): array
    {
        $job->loadMissing(['cargo', 'loadingPoint', 'deliveryPoint', 'portOfLoading', 'portOfDischarge', 'jobInvoices', 'vehicles']);
        $import = $job->shipment_type === 'import';
        $units = $job->vehicles->where('status', '!=', 'cancelled');
        $date = fn ($d) => $d?->toDateString();

        $sizes = $units->groupBy(fn ($v) => $v->vehicle_size ?: null)->filter(fn ($g, $size) => $size !== '')
            ->map(fn ($group, $size) => $group->count() . 'x' . $size)->implode(', ');
        $weight = $job->gross_weight ? rtrim(rtrim(number_format((float) $job->gross_weight, 3, '.', ''), '0'), '.') . ' ' . $job->weight_type : null;
        $packages = $job->no_of_packages ? $job->no_of_packages . ' ' . ($job->packing_type ?: 'PKGS') : null;
        $filing = $import ? [$job->be_no, $job->be_date] : [$job->sb_no, $job->sb_date];

        $shipperInvoices = $job->jobInvoices;
        $lrNos = $job->operation_type === 'road'
            ? LrRegister::where('job_id', $job->id)->where('status', 'used')->pluck('lr_no')->implode(', ')
            : null;

        return [
            'ref_no' => $filing[0],
            'ref_date' => $date($filing[1]),
            'buyer_order_no' => $job->po_number ?: $job->customer_order_no,
            'buyer_order_date' => $date($job->work_order_date),
            'dispatch_doc_no' => $shipperInvoices->isNotEmpty()
                ? $shipperInvoices->pluck('invoice_no')->implode(' & ') . ($shipperInvoices->first()->invoice_date ? ', ' . $shipperInvoices->first()->invoice_date->format('d-M-y') : '')
                : null,
            'dispatched_through' => ($job->portOfLoading ?? $job->loadingPoint)?->name,
            'bl_lr_no' => $job->mawb_no ?: ($job->hbl_awb_cn_no ?: $lrNos),
            'payment_terms' => 'BY ' . strtoupper(['road' => 'road', 'sea' => 'sea', 'air' => 'air', 'rail' => 'rail'][$job->operation_type] ?? $job->operation_type),
            'other_references' => $job->cargo?->name ?? $job->item_details,
            'destination' => ($job->portOfDischarge ?? $job->deliveryPoint)?->name,
            'vehicle_no' => $job->vessel_name
                ? trim($job->vessel_name . ' ' . $job->voyage_no)
                : ($job->operation_type === 'road' ? $units->map->displayVehicleNo()->filter()->implode(', ') : null),
            'terms_of_delivery' => collect([$weight, $sizes ?: $packages, $filing[0] ? $filing[0] . ' ' . $filing[1]?->format('d-m-Y') : null])->filter()->implode("\n") ?: null,
            'delivery_note' => null,
            'delivery_note_date' => null,
        ];
    }

    /** The job's containers (or trucks) as lines to print under a charge: number, size, seal. */
    public function unitList(Job $job): ?string
    {
        $units = $job->vehicles()->where('status', '!=', 'cancelled')->orderBy('id')->get();

        if ($units->isEmpty()) {
            return null;
        }

        return collect([$job->operation_type === 'road' ? 'Vehicle No  SIZE' : 'Container No  SIZE  Seal No'])
            ->merge($units->map(fn ($v) => trim($v->displayVehicleNo() . ' ' . $v->vehicle_size . ' ' . $v->seal_no)))
            ->implode("\n");
    }
}
