<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Completed sale · ASDIG POS</title>
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
</head>
@php
    $appearance = App\Operations\StoreSettings::get('store-config');
@endphp
<body class="register-page" data-pos-theme="{{ $appearance['register_theme'] }}" data-pos-appearance="{{ $appearance['register_appearance'] }}">
    @php
        $details = $sale->details ?? [];
        $tax = $details['tax'] ?? [];
        $money = fn ($amount) => 'Rp '.number_format($amount, 0, ',', '.');
    @endphp
    <main class="register-shell">
        <header class="register-header register-card-heading">
            <div><span class="register-store">ASDIG POS</span><h1>Completed sale</h1></div>
            <a href="{{ route('register.index') }}">Back to register</a>
        </header>
        @fragment('transaction')
        <div class="register-transaction">
            <div class="register-workspace">
                <section class="register-card">
                    <h2>Ordered items</h2>
                    <div class="register-held-table-wrap">
                        <table class="register-held-table">
                            <thead><tr><th scope="col">Item</th><th scope="col">Unit price after discount</th><th scope="col">Qty</th><th scope="col">Discount</th><th scope="col">Amount</th></tr></thead>
                            <tbody>
                                @foreach ($sale->lines as $line)
                                    @php
                                        $discount = $details['line_discounts'][$line->id] ?? 0;
                                        $lineTax = empty($tax['inclusive']) ? ($tax['lines'][$line->id]['amount'] ?? 0) : 0;
                                    @endphp
                                    <tr>
                                        <th scope="row">{{ $line->name }}
                                            @foreach ($details['line_modifiers'][$line->id] ?? [] as $modifier)
                                                <small class="register-transaction-modifier">+ {{ $modifier }}</small>
                                            @endforeach
                                        </th>
                                        <td>{{ $money($line->unit_price) }}</td>
                                        <td>{{ $line->quantity }}</td>
                                        <td>{{ is_array($discount) ? $money($discount['amount']).' / unit' : $discount.'%' }}</td>
                                        <td>{{ $money($line->unit_price * $line->quantity + $lineTax) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
                <section class="register-card register-transaction-summary">
                    <h2>Order summary</h2>
                    <dl>
                        <div><dt>Reference</dt><dd>{{ $sale->receiptNumber() }}</dd></div>
                        <div><dt>Date</dt><dd>{{ $sale->occurred_on }}</dd></div>
                        @if (($details['mode'] ?? null) === 'cafe')
                            @if (filled($details['table'] ?? null))
                                <div><dt>Table</dt><dd>{{ $details['table'] }}{{ $details['table_group'] ?? '' }}</dd></div>
                            @endif
                            @if ($queue = $details['serving_queue'] ?? null)
                                <div><dt>Serving number</dt><dd>{{ $queue['number'] }}{{ $queue['date'] !== $sale->occurred_on ? ' · '.$queue['date'] : '' }}</dd></div>
                            @endif
                        @endif
                        <div><dt>Customer</dt><dd>{{ $sale->customer?->name ?? 'Walk-in' }}</dd></div>
                        <div><dt>Items</dt><dd>{{ $sale->lines->sum('quantity') }}</dd></div>
                        <div><dt>Subtotal after discounts</dt><dd>{{ $money($sale->amount - (empty($tax['inclusive']) ? ($tax['total'] ?? 0) : 0)) }}</dd></div>
                        <div><dt>{{ empty($tax['inclusive']) ? 'Tax' : 'Tax included' }}</dt><dd>{{ $money($tax['total'] ?? 0) }}</dd></div>
                        <div class="register-transaction-total"><dt>Total</dt><dd>{{ $money($sale->amount) }}</dd></div>
                        <div><dt>Payment method</dt><dd>{{ Illuminate\Support\Str::headline($details['payment_method'] ?? '—') }}</dd></div>
                        @foreach (['cash_received' => 'Cash received', 'change_due' => 'Change', 'second_payment_amount' => 'Second payment', 'invoice_amount' => 'Invoiced', 'exchange_credit' => 'Exchange credit', 'exchange_cash' => 'Cash collected'] as $field => $label)
                            @isset($details[$field])
                                <div><dt>{{ $label }}</dt><dd>{{ $money($details[$field]) }}</dd></div>
                            @endisset
                        @endforeach
                        @foreach (['invoice_reference' => 'Invoice reference', 'invoice_due_on' => 'Invoice due date', 'qris_reference' => 'QRIS reference', 'card_reference' => 'Terminal reference', 'transfer_reference' => 'Transfer reference', 'notes' => 'Sale comment'] as $field => $label)
                            @if (filled($details[$field] ?? null))
                                <div><dt>{{ $label }}</dt><dd>{{ $details[$field] }}</dd></div>
                            @endif
                        @endforeach
                    </dl>
                    <footer class="register-transaction-actions">
                        @if (auth()->user()->hasModulePermission('register', 'receipt'))
                        <a class="register-secondary" data-history-open-receipt href="{{ route('register.receipt', $sale) }}" target="_blank" rel="noopener">Open receipt</a>
                        @endif
                        @if ($printAction = \App\Operations\ReceiptPrint::allowedAction($sale, auth()->user()))
                            <a href="{{ route('register.receipt', [$sale, 'print' => 1]) }}" target="_blank" rel="noopener"><x-receipt-icon name="print" /> {{ $printAction === 'reprint-receipt' ? 'Reprint' : 'Print' }} receipt</a>
                        @endif
                    </footer>
                </section>
            </div>
        </div>
        @endfragment
    </main>
</body>
</html>
