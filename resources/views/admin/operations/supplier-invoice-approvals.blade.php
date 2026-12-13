@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'operation_status'])

    <section class="inventory-panel">
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead>
                    <tr><th scope="col">Invoice</th><th scope="col">Supplier</th><th scope="col">Balance</th><th scope="col">Differences</th><th scope="col">Approval</th></tr>
                </thead>
                <tbody>
                    @forelse ($invoices as $invoice)
                        @php
                            $review = $reviews[$invoice->id];
                            $canDecide = $review['required']
                                && ($invoice->details['purchase_match_by'] ?? null) != auth()->id()
                                && \App\Operations\SupplierInvoiceApproval::canReview(auth()->user(), 'edit');
                        @endphp
                        <tr>
                            <th scope="row">
                                @if (auth()->user()->hasModulePermission('invoices.suppliers', 'view'))
                                    <a href="{{ route('admin.invoices.suppliers.show', $invoice) }}">{{ $invoice->title }}</a>
                                @else
                                    {{ $invoice->title }}
                                @endif
                                <br><small>{{ $invoice->reference ?? '#'.$invoice->id }}</small>
                            </th>
                            <td>{{ $invoice->related?->title ?? '—' }}</td>
                            <td>Rp {{ number_format($invoice->balance, 0, ',', '.') }}</td>
                            <td>
                                @foreach ($review['result']['rows'] ?? [] as $row)
                                    @if ($row['flags'])
                                        <div>
                                            <strong>{{ $row['name'] }}</strong>
                                            <p>Quantity · Ordered {{ $row['ordered'] ?? '—' }} · Received {{ $row['received'] }} · Billed {{ $row['billed'] }}</p>
                                            <p>Unit price (IDR) · Order {{ $row['order_cost'] ?? '—' }} · Receipts {{ $row['receipt_costs'] ? implode(', ', $row['receipt_costs']) : '—' }} · Invoice {{ $row['invoice_cost'] ?? '—' }}</p>
                                            <p>{{ implode('. ', $row['flags']) }}</p>
                                        </div>
                                    @endif
                                @endforeach
                                @if (! $review['required']) — @endif
                            </td>
                            <td>
                                <strong>{{ $review['label'] }}</strong>
                                @if ($review['approval'])
                                    <p>{{ $review['approval']['reviewer_name'] }} · {{ $review['approval']['note'] }}</p>
                                @endif
                                @if ($canDecide)
                                    <form method="post" action="{{ route('admin.supplier-invoice-approvals.decide', $invoice) }}">
                                        @csrf
                                        <input type="hidden" name="fingerprint" value="{{ $review['fingerprint'] }}">
                                        <label>Decision note <input name="note" maxlength="500" required></label>
                                        <div class="inventory-inline">
                                            <button name="decision" value="approved">Approve</button>
                                            <button name="decision" value="declined" class="inventory-secondary">Decline</button>
                                        </div>
                                    </form>
                                @elseif ($review['required'] && ($invoice->details['purchase_match_by'] ?? null) == auth()->id())
                                    <p>Another supervisor must review your match.</p>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No unpaid matched supplier invoices.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $invoices->links() }}
    </section>
@endsection
