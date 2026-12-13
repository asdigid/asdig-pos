@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'operation_status'])
    <section class="inventory-panel">
        <a href="{{ route('admin.invoices.suppliers.aging', ['supplier' => $batch->related_id]) }}">Back to Payables Aging</a>
        <a href="{{ route('admin.invoices.suppliers.reconciliation', ['batch' => $batch->id]) }}">Payment reconciliation</a>
        <dl class="inventory-fields">
            <div><dt>Payment reference</dt><dd>{{ $batch->details['payment_reference'] }}</dd></div>
            <div><dt>Supplier</dt><dd>{{ $batch->related?->title ?? '—' }}</dd></div>
            <div><dt>Recorded on</dt><dd>{{ $batch->occurred_on }}</dd></div>
            <div><dt>Recorded by</dt><dd>{{ $batch->user?->name ?? '—' }}</dd></div>
            <div><dt>Total paid</dt><dd>Rp {{ number_format($batch->amount, 0, ',', '.') }}</dd></div>
        </dl>
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr><th scope="col">Invoice</th><th scope="col">Paid amount</th></tr></thead>
                <tbody>
                    @foreach ($batch->details['invoices'] as $invoice)
                        <tr>
                            <th scope="row"><a href="{{ route('admin.invoices.suppliers.show', $invoice['id']) }}">{{ $invoice['title'] }}</a></th>
                            <td>Rp {{ number_format($invoice['amount'], 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection
