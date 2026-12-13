@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'operation_status'])
    <section class="inventory-panel">
        <form action="{{ route('admin.reports.payments') }}" method="get" class="inventory-inline">
            <label>From <input type="date" name="from" value="{{ $from }}" required></label>
            <label>To <input type="date" name="to" value="{{ $to }}" required></label>
            <label>Location
                <select name="location">
                    <option value="">All locations</option>
                    @foreach ($locations as $outlet)
                        <option value="{{ $outlet->id }}" @selected((string) $location === (string) $outlet->id)>{{ $outlet->title }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit">Apply filters</button>
        </form>
        <p class="pos-muted">Cash excludes change. Invoice balances show credit issued at checkout. Refunds and later invoice payments are outside this checkout summary. A split sale counts once for each method used.</p>
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr><th scope="col">Payment method</th><th scope="col">Sales using method</th><th scope="col">Amount (IDR)</th></tr></thead>
                <tbody>
                    @forelse (array_intersect_key($methods, $totals) as $key => $label)
                        <tr><th scope="row">{{ $label }}</th><td>{{ $totals[$key]['count'] }}</td><td>{{ number_format($totals[$key]['amount'], 0, ',', '.') }}</td></tr>
                    @empty
                        <tr><td colspan="3">No completed sales match these filters.</td></tr>
                    @endforelse
                </tbody>
                <tfoot><tr><th scope="row">Total · unique sales</th><td>{{ $saleCount }}</td><td>{{ number_format($total, 0, ',', '.') }}</td></tr></tfoot>
            </table>
        </div>
    </section>
    <section class="inventory-panel">
        <h2>Split payments</h2>
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr><th scope="col">Combination</th><th scope="col">Sales</th><th scope="col">Cash (IDR)</th><th scope="col">Other amount (IDR)</th></tr></thead>
                <tbody>
                    @forelse ($splits as $key => $split)
                        <tr><th scope="row">Cash + {{ $methods[$key] }}</th><td>{{ $split['count'] }}</td>
                            <td>{{ number_format($split['cash'], 0, ',', '.') }}</td><td>{{ number_format($split['second'], 0, ',', '.') }}</td></tr>
                    @empty
                        <tr><td colspan="4">No split payments match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
