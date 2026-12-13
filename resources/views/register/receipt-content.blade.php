<section class="pos-receipt pos-receipt-print" data-paper-width="{{ (int) $template['width'] }}" style="--receipt-width: {{ (int) $template['width'] }}mm">
    @if ($kitchen)
        <strong>{{ $sale->location?->title ?? $store['store_name'] }}</strong>
        <h2>Kitchen ticket</h2>
    @else
        @include('register.receipt-heading', ['location' => $sale->location])
    @endif
    <p>{{ $kitchen ? $sale->reference : $sale->receiptNumber() }}<br>{{ $sale->occurred_on }}</p>
    @if ($sale->status === 'voided') <p><strong>VOIDED</strong></p> @endif
    @if ($sale->details['service'] ?? null)
        @php($service = Illuminate\Support\Str::headline($sale->details['service']))
        @php($table = $sale->details['table'] ?? null)
        <p>{{ $service.($table !== null ? ' · Table '.$table.($sale->details['table_group'] ?? '') : '') }}</p>
    @endif
    @if ($queue = $sale->details['serving_queue'] ?? null)
        <p><strong>Serving no. {{ $queue['number'] }}</strong>{{ $queue['date'] !== $sale->occurred_on ? ' · '.$queue['date'] : '' }}</p>
    @endif
    @if (! $kitchen && $template['show_customer'] && $sale->customer)
        <p>Customer · {{ $sale->customer->name }}</p>
    @endif
    <table class="pos-receipt-table">
        <thead><tr><th scope="col" class="pos-receipt-qty">Qty</th><th scope="col">Item</th>@unless ($kitchen)<th scope="col" class="pos-receipt-price">Price</th>@endunless</tr></thead>
        <tbody>
            @foreach ($sale->lines as $line)
                <tr>
                    <td class="pos-receipt-qty">{{ $line->quantity }}</td>
                    <td>
                        {{ $line->name }}
                        @if (! $kitchen && ($sale->details['line_discounts'][$line->id] ?? 0))
                            @php($lineDiscount = $sale->details['line_discounts'][$line->id])
                            <br>{{ is_array($lineDiscount) ? 'Rp '.number_format($lineDiscount['amount'], 0, ',', '.').' per unit' : $lineDiscount.'%' }} discount
                        @endif
                        @foreach ($sale->details['line_modifiers'][$line->id] ?? [] as $modifier)
                            <br>+ {{ $modifier }}
                        @endforeach
                    </td>
                    @unless ($kitchen)
                        <td><x-receipt-money :amount="$line->quantity * $line->unit_price" /></td>
                    @endunless
                </tr>
            @endforeach
        </tbody>
        @unless ($kitchen)
            <tfoot>
                @if ($sale->details['tax'] ?? null)
                    @php($tax = $sale->details['tax'])
                    @unless ($tax['inclusive'])
                        <tr><th colspan="2" scope="row">Subtotal</th><td><x-receipt-money :amount="$sale->amount - $tax['total']" /></td></tr>
                    @endunless
                    <tr><th colspan="2" scope="row">{{ $tax['inclusive'] ? 'Tax included' : 'Tax' }}</th><td><x-receipt-money :amount="$tax['total']" /></td></tr>
                @endif
                <tr class="pos-receipt-total"><th colspan="2" scope="row">Total</th><td><x-receipt-money :amount="$sale->amount" /></td></tr>
                @if ($template['show_payment'] && ($account = $sale->details['customer_account'] ?? null))
                    @if ($account['points_used'] > 0)
                        <tr><th colspan="2" scope="row">Points redeemed ({{ number_format($account['points_used']) }})</th><td><x-receipt-money :amount="$account['points_value']" /></td></tr>
                    @endif
                    @if ($account['credit_used'] > 0)
                        <tr><th colspan="2" scope="row">Store credit used</th><td><x-receipt-money :amount="$account['credit_used']" /></td></tr>
                    @endif
                @endif
                @if ($template['show_payment'] && isset($sale->details['cash_received']))
                    <tr><th colspan="2" scope="row">Cash received</th><td><x-receipt-money :amount="$sale->details['cash_received']" /></td></tr>
                    @if (isset($sale->details['change_due']))
                        <tr><th colspan="2" scope="row">Change</th><td><x-receipt-money :amount="$sale->details['change_due']" /></td></tr>
                    @endif
                @endif
            </tfoot>
        @endunless
    </table>
    @if (($kitchen || ($sale->details['receipt_note'] ?? false)) && ($sale->details['notes'] ?? null))
        <p>{{ $sale->details['notes'] }}</p>
    @endif
    @unless ($kitchen)
        @if (($sale->details['customer_account']['points_earned'] ?? 0) > 0)
            <p>Points earned · {{ number_format($sale->details['customer_account']['points_earned']) }}</p>
        @endif
        @if ($template['show_payment'])
            <p>Payment · {{ Illuminate\Support\Str::headline($sale->details['payment_method']) }}</p>
            @if (isset($sale->details['second_payment_amount']))
                <p>{{ Illuminate\Support\Str::headline(substr($sale->details['payment_method'], 5)) }} payment · Rp {{ number_format($sale->details['second_payment_amount'], 0, ',', '.') }}</p>
            @endif
            @if (isset($sale->details['exchange_credit']))
                <p>Exchange credit · Rp {{ number_format($sale->details['exchange_credit'], 0, ',', '.') }}<br>
                    Cash collected · Rp {{ number_format($sale->details['exchange_cash'], 0, ',', '.') }}</p>
            @endif
            @if (empty($shared) && isset($sale->details['qris_reference']))
                <p>QRIS reference · {{ $sale->details['qris_reference'] }}</p>
            @endif
            @if (empty($shared) && isset($sale->details['transfer_reference']))
                <p>Transfer reference · {{ $sale->details['transfer_reference'] }}
                    @if (!empty($sale->details['transfer_bank'])) · {{ $sale->details['transfer_bank'] }} @endif
                </p>
            @endif
            @if (empty($shared) && isset($sale->details['card_reference']))
                <p>Terminal reference · {{ $sale->details['card_reference'] }}
                    @if (!empty($sale->details['card_provider'])) · {{ $sale->details['card_provider'] }} @endif
                    @if (!empty($sale->details['card_network'])) · {{ $sale->details['card_network'] }} @endif
                </p>
            @endif
            @if (isset($sale->details['invoice_reference']))
                <p>Invoiced · Rp {{ number_format($sale->details['invoice_amount'], 0, ',', '.') }}<br>
                    Invoice {{ $sale->details['invoice_reference'] }} · Due {{ $sale->details['invoice_due_on'] }}</p>
            @endif
        @endif
        @if ($template['show_footer'] && filled($template['footer']))
            <p>{{ $template['footer'] }}</p>
        @endif
    @endunless
</section>
