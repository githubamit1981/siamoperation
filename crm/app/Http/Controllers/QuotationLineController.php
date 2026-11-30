<?php

namespace App\Http\Controllers;

use App\Models\Quotation;
use App\Models\QuotationLine;
use App\Services\Quotations\QuotationLineEditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use RuntimeException;

/** Changes or removes one charge of a quotation from its page, with the change carried to its jobs at once. */
class QuotationLineController extends Controller
{
    public function __construct(private readonly QuotationLineEditor $editor)
    {
    }

    public function store(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorize('quotations.edit');

        try {
            $result = $this->editor->add($quotation, $this->rules($request));
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $this->message('Charge added.', $result));
    }

    public function update(Request $request, Quotation $quotation, QuotationLine $line): RedirectResponse
    {
        $this->guard($quotation, $line);
        $data = $this->rules($request);

        try {
            $result = $this->editor->update($line, $data);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $this->message('Charge saved.', $result));
    }

    public function destroy(Request $request, Quotation $quotation, QuotationLine $line): RedirectResponse
    {
        $this->guard($quotation, $line);
        abort_unless($request->user()->isAdmin(), 403, 'Only Admin can remove a charge from a quotation.');

        try {
            $result = $this->editor->delete($line);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $this->message('Charge removed.', $result));
    }

    private function rules(Request $request): array
    {
        return $request->validate([
            'charge_head_id' => ['nullable', 'exists:charge_heads,id'],
            'vehicle_type_id' => ['nullable', 'exists:vehicle_types,id'],
            'description' => ['nullable', 'string', 'max:191', 'required_without:charge_head_id'],
            'basis' => ['required', Rule::in(array_keys(QuotationLineEditor::BASES))],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'rate' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ]);
    }

    private function guard(Quotation $quotation, QuotationLine $line): void
    {
        $this->authorize('quotations.edit');
        abort_unless($line->quotation_id === $quotation->id, 404);
    }

    private function message(string $done, array $result): string
    {
        $message = $done;

        if ($result['jobs']->isNotEmpty()) {
            $message .= ' Job ' . $result['jobs']->pluck('job_no')->join(', ') . ' updated with the new sell.';
        }

        if (($result['drafts_trimmed'] ?? collect())->isNotEmpty()) {
            $message .= ' The charge was taken off ' . $result['drafts_trimmed']->count() . ' draft ' . Str::plural('invoice', $result['drafts_trimmed']->count()) . ' and the totals worked out again.';
        }

        if (($result['drafts_removed'] ?? collect())->isNotEmpty()) {
            $message .= ' ' . $result['drafts_removed']->count() . ' draft ' . Str::plural('invoice', $result['drafts_removed']->count()) . ' billing only this charge ' . ($result['drafts_removed']->count() === 1 ? 'was' : 'were') . ' deleted.';
        }

        if (($result['drafts_stale'] ?? collect())->isNotEmpty()) {
            $message .= ' A draft invoice still shows the old figure for this charge: delete it and generate it again to bill the new one.';
        }

        if ($result['billed']->isNotEmpty()) {
            $message .= ' Note: job ' . $result['billed']->pluck('job_no')->join(', ') . ' is already billed. Raise a debit or credit note for the difference.';
        }

        return $message;
    }
}
