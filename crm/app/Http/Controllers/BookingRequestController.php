<?php

namespace App\Http\Controllers;

use App\Models\BookingRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Staff side of customer requests from the portal: see what is waiting, decline one with a reason, start a job from a
 * booking, or a quotation from a quotation request; and open the documents the customer attached.
 */
class BookingRequestController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('jobs.view');

        $status = $request->input('status', 'new');

        return view('booking-requests.index', [
            'requests' => BookingRequest::query()->visibleTo($request->user())->with(['customer', 'job', 'quotation', 'handler', 'files'])
                ->when($status !== 'all', fn ($q) => $q->where('status', $status))
                ->latest('id')->paginate(\App\Support\Pager::size(25))->withQueryString(),
            'counts' => BookingRequest::query()->visibleTo($request->user())->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status'),
            'status' => $status,
        ]);
    }

    public function decline(Request $request, BookingRequest $bookingRequest): RedirectResponse
    {
        $this->authorize('jobs.create');
        abort_unless(BookingRequest::query()->visibleTo($request->user())->whereKey($bookingRequest->id)->exists(), 403);

        $data = $request->validate(['response_note' => ['required', 'string', 'min:5', 'max:500']]);

        if ($bookingRequest->status !== 'new') {
            return back()->with('error', 'This request has already been dealt with.');
        }

        $bookingRequest->update([
            'status' => 'declined', 'response_note' => $data['response_note'], 'handled_by' => $request->user()->id, 'handled_at' => now(),
        ]);

        return back()->with('success', 'Request declined. The customer sees your reason in their portal.');
    }

    /** A document the customer attached to a request, for staff who may see that request. */
    public function file(Request $request, int $file): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorize('jobs.view');

        $found = \App\Models\BookingRequestFile::whereHas('bookingRequest', fn ($q) => $q->visibleTo($request->user()))->findOrFail($file);
        abort_unless(\Illuminate\Support\Facades\Storage::disk('local')->exists($found->file_path), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->download($found->file_path, $found->original_name);
    }
}
