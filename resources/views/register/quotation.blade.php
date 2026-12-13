<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quotation {{ $quote->reference }}</title>
</head>
<body>
    <main>
        @isset($backUrl)<a href="{{ $backUrl }}">Back to quotations</a>@endisset
        <h1>Quotation</h1>
        <p>{{ $quote->reference }} · {{ $quote->occurred_on }}</p>
        @if ($quote->details['expires_on'] ?? null)
            <p>Valid through {{ $quote->details['expires_on'] }}</p>
        @endif
        @if ($quote->customer)
            <p>{{ $quote->customer->name }}</p>
        @endif
        <table>
            <thead><tr><th scope="col">Item</th><th scope="col">Quantity</th><th scope="col">Unit price</th></tr></thead>
            <tbody>
                @foreach ($quote->lines as $line)
                    <tr><td>{{ $line->name }}</td><td>{{ $line->quantity }}</td><td>Rp {{ number_format($line->unit_price, 0, ',', '.') }}</td></tr>
                @endforeach
            </tbody>
        </table>
        @if (isset($quote->details['tax']))
            <p>{{ $quote->details['tax']['inclusive'] ? 'Tax included' : 'Tax' }} · Rp {{ number_format($quote->details['tax']['total'], 0, ',', '.') }}</p>
        @endif
        <p>Total · Rp {{ number_format($quote->amount, 0, ',', '.') }}</p>
        @if ($quote->details['notes'] ?? null)
            <p>{{ $quote->details['notes'] }}</p>
        @endif
        <button type="button" onclick="window.print()">Print quotation</button>
    </main>
    @if (request()->boolean('print'))
        <script>window.addEventListener('load', () => window.print(), { once: true });</script>
    @endif
</body>
</html>
