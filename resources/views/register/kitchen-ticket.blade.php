@php($currentSummary = $currentSummary ?? false)
@php($showCheckColumn = $customerSlip || $currentSummary)
@php($heading = $currentSummary ? 'Current order summary' : ($cancellation ? 'Kitchen cancellation ticket' : ($customerSlip ? 'Customer order slip' : 'Kitchen ticket')))
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $heading }} · ASDIG POS</title>
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
</head>
<body class="register-receipt-page">
    <div class="register-receipt-actions">
        <a href="{{ route('register.index') }}">Back to register</a>
        <button type="button" data-print-labels>{{ $currentSummary ? 'Print summary' : ($customerSlip ? 'Print slip' : 'Print ticket') }}</button>
        @if (! $customerSlip && $customerSlipUrl)
            <a href="{{ $customerSlipUrl }}">Open customer slip</a>
        @endif
    </div>
    <section class="pos-receipt pos-receipt-print" data-paper-width="{{ (int) $template['width'] }}" style="--receipt-width: {{ (int) $template['width'] }}mm">
        <h1>{{ $heading }}</h1>
        @if ($cancellation) <p><strong>CANCELLED</strong></p> @endif
        <p>{{ $print['title'] }} · {{ $hold->reference }}</p>
        @if ($queue = $hold->details['serving_queue'] ?? null)
            <p><strong>Serving no. {{ $queue['number'] }}</strong> · {{ $queue['date'] }}</p>
        @endif
        @unless ($currentSummary)
            <p><strong>{{ $print['label'] }}</strong></p>
        @endunless
        <table class="pos-receipt-table">
            <thead>
                <tr>
                    <th scope="col">Item</th>
                    <th scope="col" class="pos-receipt-qty">Qty</th>
                    <th scope="col">Remarks</th>
                    @if ($showCheckColumn) <th scope="col" class="pos-receipt-qty">Check</th> @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($lines as $line)
                    <tr>
                        <td>{{ $line['name'] }}</td>
                        <td class="pos-receipt-qty">{{ $line['quantity'] }}</td>
                        <td>
                            @foreach ($line['modifiers'] as $modifier)
                                <div>+ {{ $modifier }}</div>
                            @endforeach
                        </td>
                        @if ($showCheckColumn)
                            <td class="pos-receipt-qty"><span class="pos-order-slip-check" aria-label="Space for a handwritten checkmark"></span></td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($print['notes'])
            <p><strong>Order notes</strong><br>{{ $print['notes'] }}</p>
        @endif
    </section>
</body>
</html>
