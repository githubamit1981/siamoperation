<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Job;
use App\Models\JobVehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Proof of delivery for one vehicle: who received it, when, whether it arrived whole, and the signed Receiving Challan.
 * The challan is already one of the originals that must be in hand before a job can be billed, so recording it here counts
 * towards that; the signed copy is shown to the customer in their portal.
 */
class VehiclePodController extends Controller
{
    private const ALLOWED = 'pdf,jpg,jpeg,png';

    public function store(Request $request, JobVehicle $vehicle): RedirectResponse
    {
        $this->authorize('vehicles.edit');
        abort_unless(Job::query()->visibleTo($request->user())->whereKey($vehicle->job_id)->exists(), 403);

        $data = $request->validate([
            'pod_received_by' => ['required', 'string', 'max:191'],
            'pod_received_at' => ['required', 'date', 'before_or_equal:now'],
            'pod_condition' => ['required', 'in:ok,shortage,damage'],
            'pod_note' => ['nullable', 'string', 'max:1000', 'required_unless:pod_condition,ok'],
            'file' => ['nullable', 'file', 'mimes:' . self::ALLOWED, 'max:200'],
        ], ['pod_note.required_unless' => 'Describe the shortage or damage.']);

        $vehicle->update([
            'pod_received_by' => strip_tags($data['pod_received_by']),
            'pod_received_at' => $data['pod_received_at'],
            'pod_condition' => $data['pod_condition'],
            'pod_note' => isset($data['pod_note']) ? strip_tags($data['pod_note']) : null,
            'pod_recorded_by' => $request->user()->id,
        ]);

        $challan = DocumentType::where('name', 'Receiving Challan')->first();

        if ($challan) {
            // The challan is now in hand for this vehicle, which is what the billing check looks for.
            $vehicle->job->documentSubmissions()->firstOrCreate(
                ['job_vehicle_id' => $vehicle->id, 'document_type_id' => $challan->id],
                ['state' => 'received', 'received_on' => \Illuminate\Support\Carbon::parse($data['pod_received_at'])->toDateString()]
            );

            if ($file = $request->file('file')) {
                $vehicle->job->documents()->create([
                    'document_type_id' => $challan->id,
                    'title' => 'Signed Receiving Challan, ' . $vehicle->displayVehicleNo(),
                    'file_path' => $file->store("documents/jobs/{$vehicle->job_id}", 'local'),
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getClientMimeType(),
                    'size_bytes' => $file->getSize(),
                    'version' => (Document::where('documentable_type', Job::class)->where('documentable_id', $vehicle->job_id)->where('document_type_id', $challan->id)->max('version') ?? 0) + 1,
                    'is_original_received' => false,
                    'is_customer_visible' => true,
                    'uploaded_by' => $request->user()->id,
                ]);
            }
        }

        return back()->with('success', 'Delivery proof recorded for ' . $vehicle->displayVehicleNo() . '.');
    }
}
