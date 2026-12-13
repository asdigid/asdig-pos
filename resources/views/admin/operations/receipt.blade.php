@extends('admin.page')

@section('workspace')
    <div class="inventory-inline pos-dashboard-actions">
        <a href="{{ route('admin.sales.show', $sale) }}">Back to sale</a>
        @if ($printAction)
            <a class="inventory-button" href="{{ route('admin.sales.receipt', [$sale, 'print' => 1]) }}">{{ $printAction === 'reprint-receipt' ? 'Reprint receipt' : 'Print receipt' }}</a>
        @endif
    </div>
    @include('register.receipt-content', ['kitchen' => false])
@endsection
