<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Return receipt · ASDIG POS</title>
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
</head>
<body class="register-receipt-page" @if ($autoPrint) data-print-on-load @endif>
    <div class="register-receipt-actions">
        <a href="{{ $backUrl ?? route('register.index') }}">{{ $backLabel ?? 'Back to register' }}</a>
        @if ($printAction)
            <a href="{{ route($printRoute ?? 'register.return.receipt', [$return, 'print' => 1]) }}"><x-receipt-icon name="print" /> {{ $printAction === 'reprint-receipt' ? 'Reprint return receipt' : 'Print return receipt' }}</a>
        @endif
    </div>
    @fragment('receipt')
    @php
        $details = $return->details ?? [];
    @endphp
    <section class="pos-receipt pos-receipt-print" data-paper-width="{{ (int) $template['width'] }}" style="--receipt-width: {{ (int) $template['width'] }}mm">
        <strong>{{ $return->location?->title ?? $store['store_name'] }}</strong>
        <h2>Return receipt</h2>
        <p>{{ $return->reference }}<br>{{ $return->occurred_on }}</p>
        @if ($return->related?->kind === 'sales')
            <p>Original receipt · {{ $return->related->receiptNumber() }}</p>
        @endif
        @if ($template['show_customer'] && $return->customer)
            <p>Customer · {{ $return->customer->name }}</p>
        @endif
        <table class="pos-receipt-table">
            <thead><tr><th scope="col" class="pos-receipt-qty">Qty</th><th scope="col">Item</th><th scope="col" class="pos-receipt-price">Price</th></tr></thead>
            <tbody>
                @foreach ($return->lines as $line)
                    <tr><td class="pos-receipt-qty">−{{ $line->quantity }}</td><td>{{ $line->name }}</td><td><x-receipt-money :amount="-($line->unit_price * $line->quantity)" /></td></tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="pos-receipt-total"><th colspan="2" scope="row">Total returned</th><td><x-receipt-money :amount="-$return->amount" /></td></tr>
                @if ($details['points_restored'] ?? 0)
                    <tr><th colspan="2" scope="row">Points restored</th><td>{{ number_format($details['points_restored']) }}</td></tr>
                @endif
                @foreach ($details['refunds'] ?? [] as $method => $amount)
                    <tr><th colspan="2" scope="row">{{ Illuminate\Support\Str::headline($method) }} refund</th><td><x-receipt-money :amount="$amount" /></td></tr>
                @endforeach
                @foreach (['invoice_credit' => 'Invoice credit', 'exchange_credit' => 'Exchange credit'] as $field => $label)
                    @if ($details[$field] ?? 0)
                        <tr><th colspan="2" scope="row">{{ $label }}</th><td><x-receipt-money :amount="$details[$field]" /></td></tr>
                    @endif
                @endforeach
            </tfoot>
        </table>
    </section>
    @endfragment
</body>
</html>
