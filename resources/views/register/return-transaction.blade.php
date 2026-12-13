<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Return · ASDIG POS</title>
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
</head>
@php
    $appearance = App\Operations\StoreSettings::get('store-config');
@endphp
<body class="register-page" data-pos-theme="{{ $appearance['register_theme'] }}" data-pos-appearance="{{ $appearance['register_appearance'] }}">
    <main class="register-shell">
        @fragment('transaction')
        @php
            $details = $sale->details ?? [];
            $money = fn ($amount) => 'Rp '.number_format($amount, 0, ',', '.');
        @endphp
        <div class="register-transaction">
            <div class="register-workspace">
                <section class="register-card">
                    <h2>Returned items</h2>
                    <div class="register-held-table-wrap">
                        <table class="register-held-table">
                            <thead><tr><th scope="col">Item</th><th scope="col">Qty</th><th scope="col">Unit return value</th><th scope="col">Amount</th></tr></thead>
                            <tbody>
                                @foreach ($sale->lines as $line)
                                    <tr><th scope="row">{{ $line->name }}</th><td>{{ $line->quantity }}</td><td>{{ $money($line->unit_price) }}</td><td>{{ $money($line->unit_price * $line->quantity) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
                <section class="register-card register-transaction-summary">
                    <h2>Return summary</h2>
                    <dl>
                        <div><dt>Reference</dt><dd>{{ $sale->reference }}</dd></div>
                        @if ($sale->related)
                            <div><dt>Original receipt</dt><dd>{{ $sale->related->receiptNumber() }}</dd></div>
                        @endif
                        <div><dt>Date</dt><dd>{{ $sale->occurred_on }}</dd></div>
                        <div><dt>Customer</dt><dd>{{ $sale->customer?->name ?? 'Walk-in' }}</dd></div>
                        <div class="register-transaction-total"><dt>Return total</dt><dd>{{ $money($sale->amount) }}</dd></div>
                        @foreach ($details['refunds'] ?? [] as $method => $amount)
                            <div><dt>{{ Illuminate\Support\Str::headline($method) }} refund</dt><dd>{{ $money($amount) }}</dd></div>
                        @endforeach
                        @foreach (['invoice_credit' => 'Invoice credit', 'exchange_credit' => 'Exchange credit'] as $field => $label)
                            @if ($details[$field] ?? 0)
                                <div><dt>{{ $label }}</dt><dd>{{ $money($details[$field]) }}</dd></div>
                            @endif
                        @endforeach
                        @foreach (['refund_reference' => 'Refund reference', 'notes' => 'Return reason'] as $field => $label)
                            @if (filled($details[$field] ?? null))
                                <div><dt>{{ $label }}</dt><dd>{{ $details[$field] }}</dd></div>
                            @endif
                        @endforeach
                    </dl>
                    <footer class="register-transaction-actions">
                        <a class="register-secondary" data-history-open-receipt href="{{ route('register.return.receipt', $sale) }}" target="_blank" rel="noopener">Open return receipt</a>
                        @if ($printAction = \App\Operations\ReceiptPrint::allowedAction($sale, auth()->user()))
                            <a href="{{ route('register.return.receipt', [$sale, 'print' => 1]) }}" target="_blank" rel="noopener"><x-receipt-icon name="print" /> {{ $printAction === 'reprint-receipt' ? 'Reprint' : 'Print' }} return receipt</a>
                        @endif
                    </footer>
                </section>
            </div>
        </div>
        @endfragment
    </main>
</body>
</html>
