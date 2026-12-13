<?php

namespace App\Http\Controllers;

use App\Models\PosRecord;
use App\Operations\InvoicePayment;
use App\Operations\SupplierInvoiceApproval;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupplierPaymentBatchController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'invoices' => 'required|list|min:1|max:25',
            'invoices.*' => 'required|integer|min:1|distinct',
            'balances' => 'required|array|max:25',
            'balances.*' => 'required|integer|min:1|max:999999999',
            'reference' => 'required|string|max:150',
            'batch_token' => 'required|uuid',
        ]);
        $ids = array_map('intval', $data['invoices']);
        sort($ids, SORT_NUMERIC);
        $findBatch = fn () => PosRecord::where('kind', 'supplier-payment-batch')
            ->where('submission_token', $data['batch_token'])->first();

        try {
            $batch = DB::transaction(function () use ($request, $data, $ids, $findBatch): PosRecord {
                // Serialize retries from the same user before looking up the batch token.
                \App\Models\User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                if ($existing = $findBatch()) {
                    return $existing;
                }
                $invoices = PosRecord::where('kind', 'supplier-invoices')->whereKey($ids)
                    ->orderBy('id')->lockForUpdate()->get();
                $supplierId = $invoices->first()?->related_id;
                if ($invoices->count() !== count($ids) || ! $supplierId
                    || $invoices->contains(fn (PosRecord $invoice) => $invoice->related_id !== $supplierId)) {
                    throw ValidationException::withMessages(['invoices' => 'Select invoices for the same supplier.']);
                }

                $reviews = SupplierInvoiceApproval::inspect($invoices, lock: true);
                $entries = [];
                foreach ($invoices as $invoice) {
                    $review = $reviews[$invoice->id];
                    if ($review['required'] && $review['decision'] !== 'approved') {
                        throw ValidationException::withMessages(['invoices' => "{$invoice->title} still requires supervisor approval."]);
                    }
                    if ($invoice->status !== 'unpaid' || $invoice->balance <= 0
                        || $invoice->balance !== (int) ($data['balances'][$invoice->id] ?? 0)) {
                        throw ValidationException::withMessages(['invoices' => "{$invoice->title} has a changed balance. Refresh Payables Aging and select the invoices again."]);
                    }
                    $entries[] = [
                        'id' => $invoice->id, 'title' => $invoice->title, 'amount' => $invoice->balance,
                    ];
                }

                $batch = PosRecord::create([
                    'kind' => 'supplier-payment-batch', 'status' => 'posted', 'title' => 'Supplier payment batch',
                    'reference' => (string) Str::ulid(), 'submission_token' => $data['batch_token'],
                    'related_id' => $supplierId, 'user_id' => $request->user()->id,
                    'occurred_on' => now(config('inventory.timezone'))->toDateString(),
                    'amount' => array_sum(array_column($entries, 'amount')),
                    'details' => ['payment_reference' => $data['reference'], 'invoices' => $entries],
                ]);
                foreach ($invoices as $invoice) {
                    InvoicePayment::post($invoice, $invoice->balance, $data['reference']);
                }

                return $batch;
            }, 5);
        } catch (UniqueConstraintViolationException $exception) {
            $batch = $findBatch() ?? throw $exception;
        }

        $entries = $batch->details['invoices'];
        abort_unless($batch->user_id === $request->user()->id, 403);
        if ($batch->details['payment_reference'] !== $data['reference']
            || array_column($entries, 'id') !== $ids
            || collect($entries)->contains(fn (array $entry) => $entry['amount'] !== (int) ($data['balances'][$entry['id']] ?? 0))) {
            throw ValidationException::withMessages(['invoices' => 'That submission token belongs to a different batch. Refresh the report and try again.']);
        }

        return to_route('admin.invoices.suppliers.batch-show', $batch)->with('operation_status', 'Payment batch recorded.');
    }

    public function show(int $record): View
    {
        $batch = PosRecord::where('kind', 'supplier-payment-batch')->with(['related', 'user'])->findOrFail($record);

        return view('admin.operations.supplier-payment-batch', [
            'title' => 'Supplier Payment Batch',
            'description' => 'Review the payment reference and the invoices settled together.',
            'batch' => $batch,
        ]);
    }
}
