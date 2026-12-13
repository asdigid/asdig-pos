<?php

namespace App\Http\Controllers;

use App\Models\PosRecord;
use App\Operations\SupplierInvoiceApproval;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupplierInvoiceApprovalController extends Controller
{
    public function index(): View
    {
        $invoices = PosRecord::where('kind', 'supplier-invoices')->where('status', 'unpaid')
            ->whereNotNull('details->purchase_match')->with('related')->latest('id')->simplePaginate(20);

        return view('admin.operations.supplier-invoice-approvals', [
            'title' => 'Supplier Invoice Approvals',
            'description' => 'Review quantity and unit price differences before an invoice can be paid.',
            'invoices' => $invoices, 'reviews' => SupplierInvoiceApproval::inspect($invoices),
        ]);
    }

    public function decide(Request $request, int $record): RedirectResponse
    {
        $data = $request->validate([
            'fingerprint' => 'required|string|size:64',
            'decision' => 'required|in:approved,declined',
            'note' => 'required|string|max:500',
        ]);
        DB::transaction(function () use ($request, $record, $data): void {
            $invoice = PosRecord::where('kind', 'supplier-invoices')->where('status', 'unpaid')
                ->lockForUpdate()->findOrFail($record);
            abort_if(($invoice->details['purchase_match_by'] ?? null) == $request->user()->id, 403, 'Another supervisor must review your match.');
            $review = SupplierInvoiceApproval::inspect([$invoice], lock: true)[$invoice->id];
            if (! $review['required'] || ! hash_equals($review['fingerprint'], $data['fingerprint'])) {
                throw ValidationException::withMessages(['decision' => 'The match changed. Reload the page and review the current differences.']);
            }
            $invoice->update(['details' => [
                ...$invoice->details, 'purchase_match_approval' => [
                    'fingerprint' => $review['fingerprint'], 'decision' => $data['decision'],
                    'reviewer_id' => $request->user()->id, 'reviewer_name' => $request->user()->name,
                    'note' => $data['note'], 'reviewed_at' => now(config('inventory.timezone'))->toDateTimeString(),
                ],
            ]]);
            $invoice->postings()->create([
                'action' => 'invoice-'.$data['decision'], 'note' => $request->user()->name.' · '.$data['note'],
            ]);
        }, 5);

        return back()->with('operation_status', 'Invoice decision saved.');
    }
}
