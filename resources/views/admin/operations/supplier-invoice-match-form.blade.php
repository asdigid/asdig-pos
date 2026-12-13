@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'operation_status'])
    <section class="inventory-panel inventory-form-panel">
        <h2>{{ $invoice->title }}</h2>
        <p>{{ $invoice->related?->title }} · Rp {{ number_format($invoice->amount, 0, ',', '.') }}</p>
        <form action="{{ route('admin.invoices.suppliers.match-update', $invoice) }}" method="post">
            @csrf
            @method('PUT')
            <div class="inventory-fields">
                <label>Purchase order
                    <select name="order_id">
                        <option value="">No purchase order selected</option>
                        @foreach ($orders as $order)
                            <option value="{{ $order->id }}" @selected((string) old('order_id', $match['order_id'] ?? '') === (string) $order->id)>
                                {{ $order->title }} · {{ $order->reference }}
                            </option>
                        @endforeach
                    </select>
                </label>
                <label>Stock receipts
                    <select name="receipt_ids[]" multiple size="6" aria-describedby="invoice-match-receipts">
                        @foreach ($receipts as $receipt)
                            <option value="{{ $receipt->id }}" @selected(in_array($receipt->id, (array) old('receipt_ids', $match['receipt_ids'] ?? [])))>
                                {{ $receipt->occurred_on }} · {{ $receipt->details['supplier_reference'] ?? $receipt->reference }} · {{ $receipt->title }}
                            </option>
                        @endforeach
                    </select>
                </label>
            </div>
            <p id="invoice-match-receipts">Select an order, one or more posted receipts, or both. When you select both, the receipts must belong to that order.</p>

            @php
                $billedLines = old('lines', collect($match['billed'] ?? [])->map(fn ($line, $id) => [
                    'item' => $id, 'quantity' => $line['quantity'], 'cost' => $line['unit_cost'],
                ])->values()->all());
            @endphp
            <fieldset class="inventory-component-list" data-inventory-components data-row-limit="50">
                <legend>Billed items</legend>
                <div data-component-rows>
                    @foreach ($billedLines ?: [[]] as $line)
                        @include('admin.operations.line', ['index' => $loop->index, 'line' => $line, 'module' => ['lines' => 'purchase']])
                    @endforeach
                </div>
                <template data-component-template>
                    @include('admin.operations.line', ['index' => 'INDEX', 'line' => [], 'module' => ['lines' => 'purchase']])
                </template>
                <button type="button" class="inventory-secondary" data-component-add hidden>Add line</button>
            </fieldset>
            <div class="inventory-inline">
                <button type="submit">Save match</button>
                <a href="{{ route('admin.invoices.suppliers.show', $invoice) }}">Back to invoice</a>
            </div>
        </form>
    </section>
@endsection
