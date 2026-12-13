<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $kitchen ? 'Kitchen Ticket' : 'Sales Receipt' }} · ASDIG POS</title>
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
</head>
<body class="register-receipt-page" @if ($autoPrint ?? false) data-print-on-load @endif>
    <div class="register-receipt-actions">
        @if (empty($shared) && empty($embedded))
            <a href="{{ route('register.index') }}">Back to register</a>
        @endif
        @if (!empty($controlledPrint))
            @if ($printAction)
                <a href="{{ route($printRoute ?? 'register.receipt', [$sale, 'print' => 1, ...(!empty($embedded) ? ['preview' => 1] : [])]) }}"><x-receipt-icon name="print" /> {{ $printAction === 'reprint-receipt' ? 'Reprint receipt' : 'Print receipt' }}</a>
            @endif
        @else
            <button type="button" data-print-labels><x-receipt-icon name="print" /> Print {{ $kitchen ? 'ticket' : 'receipt' }}</button>
        @endif
    </div>
    @fragment('receipt')
    @include('register.receipt-content')
    @if (isset($returns) && $returns->isNotEmpty())
        <section class="register-receipt-returns" aria-labelledby="receipt-return-title">
            <h2 id="receipt-return-title">Returns and exchanges</h2>
            @foreach ($returns as $return)
                <p><strong>{{ $return->reference }}</strong> · {{ $return->occurred_on }} · Rp {{ number_format($return->amount, 0, ',', '.') }}</p>
                <ul>
                    @foreach ($return->details['refunds'] ?? [] as $method => $amount)
                        <li>{{ Illuminate\Support\Str::headline($method) }} refund · Rp {{ number_format($amount, 0, ',', '.') }}</li>
                    @endforeach
                    @if ($return->details['invoice_credit'] ?? 0)
                        <li>Invoice credit · Rp {{ number_format($return->details['invoice_credit'], 0, ',', '.') }}</li>
                    @endif
                    @if ($return->details['refund_reference'] ?? null)
                        <li>Refund reference · {{ $return->details['refund_reference'] }}</li>
                    @endif
                    @if ($return->details['exchange_credit'] ?? 0)
                        <li>Exchange credit · Rp {{ number_format($return->details['exchange_credit'], 0, ',', '.') }}</li>
                    @endif
                    @if (($return->details['exchange_difference'] ?? 0) > 0)
                        <li>Cash collected · Rp {{ number_format($return->details['exchange_difference'], 0, ',', '.') }}</li>
                    @endif
                </ul>
            @endforeach
        </section>
    @endif
    @endfragment
</body>
</html>
