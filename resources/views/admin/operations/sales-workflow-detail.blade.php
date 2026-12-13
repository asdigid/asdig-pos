@extends('admin.page')

@section('workspace')
    @php
        $money = fn ($amount) => 'Rp '.number_format($amount, 0, ',', '.');
    @endphp
    <section class="inventory-panel">
        <div class="inventory-toolbar">
            <h2>{{ $record->title }}</h2>
            <div class="inventory-inline">
                @if ($isReturn)
                    <a href="{{ route('admin.register-returns') }}">Back to returns</a>
                    <a class="inventory-button" href="{{ route('admin.register-returns.receipt', $record) }}">Return receipt</a>
                @else
                    <a href="{{ route('admin.register') }}">Back to held orders</a>
                @endif
            </div>
        </div>
        <dl class="inventory-fields">
            <div><dt>Reference</dt><dd>{{ $record->reference ?? '#'.$record->id }}</dd></div>
            <div><dt>Date</dt><dd>{{ $record->occurred_on }}</dd></div>
            <div><dt>Status</dt><dd>{{ Str::headline($record->status) }}</dd></div>
            <div><dt>Cashier</dt><dd>{{ $record->user?->name ?? '—' }}</dd></div>
            <div><dt>Customer</dt><dd>{{ $record->customer?->name ?? 'Walk-in' }}</dd></div>
            <div><dt>Outlet</dt><dd>{{ $record->location?->title ?? '—' }}</dd></div>
            @if ($isReturn)
                @if ($record->related?->kind === 'sales')
                    <div><dt>Original sale</dt><dd><a href="{{ route('admin.sales.show', $record->related) }}">{{ $record->related->receiptNumber() }}</a></dd></div>
                @endif
                @if ($record->details['exchange_sale_id'] ?? null)
                    <div><dt>Replacement sale</dt><dd><a href="{{ route('admin.sales.show', $record->details['exchange_sale_id']) }}">View replacement sale</a></dd></div>
                @endif
            @else
                <div><dt>Table</dt><dd>{{ ($record->details['table'] ?? '') . ($record->details['table_group'] ?? '') ?: '—' }}</dd></div>
                <div><dt>Payment lock</dt><dd>{{ $paymentLocked ? 'Payment in progress' : 'Unlocked' }}</dd></div>
            @endif
        </dl>
        @if ($record->details['notes'] ?? null)
            <p>{{ $record->details['notes'] }}</p>
        @endif
    </section>
    <section class="inventory-panel">
        <h2>{{ $isReturn ? 'Returned items' : 'Saved cart' }}</h2>
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr><th scope="col">Item</th><th scope="col">Quantity</th><th scope="col">{{ $isReturn ? 'Line value' : 'Estimated line total' }}</th></tr></thead>
                <tbody>
                    @if ($isReturn)
                        @foreach ($record->lines as $line)
                            <tr><th scope="row">{{ $line->name }}</th><td>{{ $line->quantity }}</td><td>{{ $money($line->unit_price * $line->quantity) }}</td></tr>
                        @endforeach
                    @else
                        @foreach ($heldLines as $line)
                            <tr>
                                <th scope="row">
                                    {{ $line['name'] }}
                                    @if ($line['modifiers']) <small>{{ implode(', ', $line['modifiers']) }}</small> @endif
                                </th>
                                <td>{{ $line['quantity'] }}</td>
                                <td>{{ $line['amount'] === null ? 'Unavailable' : $money($line['amount']) }}</td>
                            </tr>
                        @endforeach
                    @endif
                </tbody>
                <tfoot><tr><th scope="row" colspan="2">{{ $isReturn ? 'Return value' : 'Estimated total' }}</th><td>{{ $isReturn ? $money($record->amount) : ($estimate === null ? 'Unavailable' : $money($estimate)) }}</td></tr></tfoot>
            </table>
        </div>
    </section>
    @if ($isReturn)
        <section class="inventory-panel">
            <h2>Settlement</h2>
            @if ($approvalId = $record->details['sales_approval_id'] ?? null)
                <p>Sales approval #{{ $approvalId }}</p>
            @endif
            <dl class="inventory-fields">
                @forelse ($record->details['refunds'] ?? [] as $tender => $amount)
                    <div><dt>{{ Str::headline($tender) }} refund</dt><dd>{{ $money($amount) }}</dd></div>
                @empty
                    <div><dt>Refund payments</dt><dd>None recorded</dd></div>
                @endforelse
                @foreach (['invoice_credit' => 'Invoice credit', 'exchange_credit' => 'Exchange credit'] as $key => $label)
                    @if ($record->details[$key] ?? 0)
                        <div><dt>{{ $label }}</dt><dd>{{ $money($record->details[$key]) }}</dd></div>
                    @endif
                @endforeach
                @if ($record->details['points_restored'] ?? 0)
                    <div><dt>Points restored</dt><dd>{{ $record->details['points_restored'] }}</dd></div>
                @endif
                @if ($record->details['refund_reference'] ?? null)
                    <div><dt>Refund reference</dt><dd>{{ $record->details['refund_reference'] }}</dd></div>
                @endif
            </dl>
        </section>
    @endif
@endsection
