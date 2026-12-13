<?php

namespace App\Http\Controllers;

use App\Operations\CustomerAccount;
use App\Models\PosRecord;
use App\Operations\SaleReceiptNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RegisterHistoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => 'required|in:all,transactions,sales,returns,quotations',
            'types' => 'sometimes|array|min:1|max:3',
            'types.*' => 'required|distinct|in:sales,customer-return,quotations',
            'q' => 'nullable|string|max:100',
            'date' => 'nullable|date_format:Y-m-d',
        ]);
        $kind = $data['kind'];
        $search = $data['q'] ?? '';
        $references = SaleReceiptNumber::lookupReferences($search);
        $receiptId = PosRecord::receiptId($search);
        $types = $data['types'] ?? match ($kind) {
            'all' => ['sales', 'customer-return', 'quotations'],
            'transactions' => ['sales', 'customer-return'],
            'returns' => ['customer-return'],
            default => [$kind],
        };
        $statuses = ['sales' => ['completed'], 'customer-return' => ['posted'], 'quotations' => ['issued', 'converted']];
        $records = PosRecord::where('user_id', $request->user()->id)
            ->where(function ($query) use ($types, $statuses) {
                foreach ($types as $type) {
                    $query->orWhere(fn ($group) => $group->where('kind', $type)->whereIn('status', $statuses[$type]));
                }
            })
            ->with(['customer', 'related'])
            ->when($data['date'] ?? null, fn ($query, $date) => $query->where('occurred_on', $date))
            ->when($search !== '', fn ($query) => $query->where(fn ($matches) => $matches
                ->whereLike('reference', "%$search%")
                ->orWhereIn('reference', $references)
                ->when($receiptId !== null, fn ($query) => $query
                    ->orWhere(fn ($sale) => $sale->where('kind', 'sales')->whereKey($receiptId)))
                ->orWhere(fn ($returns) => $returns->where('kind', 'customer-return')
                    ->whereHas('related', fn ($original) => $original->where(fn ($query) => $query
                        ->whereLike('reference', "%$search%")
                        ->orWhereIn('reference', $references)
                        ->when($receiptId !== null, fn ($query) => $query
                            ->orWhere(fn ($sale) => $sale->where('kind', 'sales')->whereKey($receiptId))))))
                ->orWhereHas('customer', fn ($customers) => $customers->whereLike('name', "%$search%"))))
            ->latest('id')->simplePaginate(20);

        $sales = $records->getCollection()->where('kind', 'sales');
        $sales->load(['lines.inventoryRecord', 'postedReturns' => fn ($query) => $query->latest('id')]);

        $returnStatus = $sales->mapWithKeys(function (PosRecord $sale) {
            $returned = $sale->returnedQuantities();
            $remaining = $sale->lines->contains(fn ($line) => ($line->inventoryRecord?->kind === 'items'
                || isset($sale->details['kit_components'][$line->id]))
                && $line->quantity > ($returned[$line->id] ?? 0));

            return [$sale->id => [
                'can_return' => $remaining && ($sale->details['payment_method'] ?? null) !== 'exchange',
                'return_status' => $sale->postedReturns->isEmpty() ? null : ($remaining ? 'partial' : 'returned'),
                'return_references' => $sale->postedReturns->pluck('reference')->all(),
            ]];
        });

        return response()->json([
            'rows' => $records->getCollection()->map(fn (PosRecord $record) => [
                'id' => $record->id, 'reference' => $record->kind === 'sales' ? $record->receiptNumber() : $record->reference, 'customer' => $record->customer?->name,
                'date' => $record->occurred_on, 'amount' => $record->amount, 'status' => ($record->details['payment_method'] ?? null) === 'exchange' ? 'exchange' : $record->status,
                'kind' => $record->kind,
                'table' => $record->kind === 'sales' && ($record->details['mode'] ?? null) === 'cafe' && filled($record->details['table'] ?? null)
                    ? $record->details['table'].($record->details['table_group'] ?? '') : null,
                'serving_number' => $record->kind === 'sales' && ($record->details['mode'] ?? null) === 'cafe'
                    ? ($record->details['serving_queue']['number'] ?? null) : null,
                ...($returnStatus[$record->id] ?? []),
                'original_reference' => $record->kind === 'customer-return' ? $record->related?->receiptNumber() : null,
                'refund_amount' => $record->kind === 'customer-return' && isset($record->details['refunds'])
                    ? array_sum($record->details['refunds']) : null,
                'transaction' => $record->kind !== 'quotations' ? route('register.transaction', $record) : null,
                'document' => match ($record->kind) {
                    'sales' => route('register.receipt', $record),
                    'quotations' => route('register.quotation', $record),
                    'customer-return' => route('register.return.receipt', $record),
                },
            ]),
            'next' => $records->hasMorePages(),
        ]);
    }

    public function quotation(Request $request, int $record): JsonResponse
    {
        $quote = PosRecord::where('kind', 'quotations')->where('status', 'issued')
            ->where('user_id', $request->user()->id)->with(['customer', 'lines'])->findOrFail($record);
        abort_if($quote->quotationExpired(), 409, 'This quotation has expired.');

        return response()->json([
            'id' => $quote->id, 'mode' => $quote->details['mode'] ?? 'retail', 'amount' => $quote->amount,
            'customer' => $quote->customer && ! $quote->customer->trashed() ? CustomerAccount::registerData($quote->customer) : null,
            'notes' => $quote->details['notes'] ?? null,
            'lines' => $quote->details['lines'] ?? $quote->lines->map(fn ($line) => [
                'item' => $line->inventory_record_id, 'quantity' => $line->quantity,
            ]),
        ]);
    }
}
