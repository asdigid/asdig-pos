@props(['amount'])
<span class="pos-receipt-money"><span>Rp</span> <span>{{ $amount < 0 ? '−' : '' }}{{ number_format(abs($amount), 0, ',', '.') }}</span></span>
