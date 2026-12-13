<section class="inventory-panel">
    <div class="inventory-toolbar">
        <h2>Purchase matching</h2>
        @if ($record->status !== 'voided' && auth()->user()->hasModulePermission('invoices.suppliers', 'edit'))
            <a class="inventory-button" href="{{ route('admin.invoices.suppliers.match', $record) }}">{{ $matchResult ? 'Edit invoice match' : 'Match to purchasing records' }}</a>
        @endif
    </div>
    <p>Approval · <strong>{{ $matchReview['label'] }}</strong></p>
    @if ($matchReview['approval'])
        <p>{{ $matchReview['approval']['reviewer_name'] }} · {{ $matchReview['approval']['reviewed_at'] }} · {{ $matchReview['approval']['note'] }}</p>
    @elseif ($matchReview['required'] && $record->status === 'unpaid')
        <p>A supervisor must approve the quantity or price differences before payment.</p>
    @endif
    @if ($record->status === 'unpaid' && $matchReview['required'] && \App\Operations\SupplierInvoiceApproval::canReview(auth()->user()))
        <p><a href="{{ route('admin.supplier-invoice-approvals') }}">Open supplier invoice approvals</a></p>
    @endif
    @if ($matchResult)
        <p><strong>{{ $matchResult['hasDifferences'] ? 'Review differences' : ($matchOrder ? 'Matched' : 'Matched to receipts') }}</strong></p>
        @if ($matchOrder)
            <p>Purchase order ·
                @if (auth()->user()->hasModulePermission('purchase-orders', 'view'))
                    <a href="{{ route('admin.purchase-orders.show', $matchOrder) }}">{{ $matchOrder->reference }}</a>
                @else
                    {{ $matchOrder->reference }}
                @endif
            </p>
        @endif
        @if ($matchReceipts->isNotEmpty())
            <ul>
                @foreach ($matchReceipts as $receipt)
                    <li>
                        @if (auth()->user()->hasModulePermission('receiving', 'view'))
                            <a href="{{ route('admin.receiving.show', $receipt) }}">{{ $receipt->reference }}</a>
                        @else
                            {{ $receipt->reference }}
                        @endif
                        · {{ Str::headline($receipt->status) }}
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($matchResult['issues'])
            <ul>
                @foreach ($matchResult['issues'] as $issue)
                    <li>{{ $issue }}</li>
                @endforeach
            </ul>
        @endif
        @php
            $money = fn ($amount) => $amount === null ? '—' : 'Rp '.number_format($amount, 0, ',', '.');
        @endphp
        <p>Billed line total · {{ $money($matchResult['lineTotal']) }}</p>
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr><th scope="col">Item</th><th scope="col">Ordered</th><th scope="col">Received</th><th scope="col">Billed</th><th scope="col">Order unit price</th><th scope="col">Receipt unit price</th><th scope="col">Invoice unit price</th><th scope="col">Differences</th></tr></thead>
                <tbody>
                    @foreach ($matchResult['rows'] as $line)
                        <tr>
                            <th scope="row">{{ $line['name'] }}</th>
                            <td>{{ $line['ordered'] ?? '—' }}</td><td>{{ $line['received'] }}</td><td>{{ $line['billed'] }}</td>
                            <td>{{ $money($line['order_cost']) }}</td>
                            <td>{{ $line['receipt_costs'] ? implode(', ', array_map($money, $line['receipt_costs'])) : '—' }}</td>
                            <td>{{ $money($line['invoice_cost']) }}</td>
                            <td>{{ $line['flags'] ? implode('. ', $line['flags']) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p>No purchasing records are linked to this invoice yet.</p>
    @endif
</section>
