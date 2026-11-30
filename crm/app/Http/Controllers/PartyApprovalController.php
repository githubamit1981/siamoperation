<?php

namespace App\Http\Controllers;

use App\Support\MasterRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Finalising a Customer, Vendor, Consignee or Agent (F-PARTY-APPROVE): only someone with the module's own
 * `.approve` permission may do this. Until then the record was saved as "pending" by MasterDataController
 * and kept out of `is_active`, so it never appeared as a choice on a job, quotation, invoice or LR.
 */
class PartyApprovalController extends Controller
{
    public function approve(Request $request, string $master, int $id): RedirectResponse
    {
        $config = $this->config($master);
        $this->authorize($config['permission'] . '.approve');

        $record = $config['model']::findOrFail($id);
        $record->update([
            'approval_status' => 'approved',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'rejection_reason' => null,
            'is_active' => true,
        ]);

        return back()->with('success', "{$config['singular']} approved.");
    }

    public function reject(Request $request, string $master, int $id): RedirectResponse
    {
        $config = $this->config($master);
        $this->authorize($config['permission'] . '.approve');

        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $record = $config['model']::findOrFail($id);

        $record->update([
            'approval_status' => 'rejected',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'rejection_reason' => trim($data['reason']),
            'is_active' => false,
        ]);

        return back()->with('success', "{$config['singular']} rejected.");
    }

    private function config(string $master): array
    {
        $config = MasterRegistry::find($master);

        abort_if(! $config || empty($config['approvable']), 404, 'This master does not need approval.');

        return $config;
    }
}
