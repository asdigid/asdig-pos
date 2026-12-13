@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'operation_status'])
    <section class="inventory-panel">
        <form action="{{ route('admin.reports.profit') }}" class="inventory-inline" method="get">
            <label>From <input type="date" name="from" value="{{ $from }}" required></label>
            <label>To <input type="date" name="to" value="{{ $to }}" required></label>
            <label>Outlet
                <select name="location">
                    <option value="">All outlets</option>
                    @foreach ($locations as $id => $name)
                        <option value="{{ $id }}" @selected((string) $id === (string) $location)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit">Apply filters</button>
            <a href="{{ route('admin.reports.profit') }}">Reset</a>
        </form>
        <p class="pos-muted">Net sales exclude tax and reflect verified returns on the date they were posted, at the original sale outlet.</p>
    </section>

    @php
        $money = fn ($amount) => 'Rp '.number_format($amount, 0, ',', '.');
        $profit = fn ($row) => $row['covered_revenue'] - $row['cost'];
        $margin = fn ($row) => $row['covered_revenue'] > 0
            ? number_format(100 * $profit($row) / $row['covered_revenue'], 2, ',', '.').'%' : '—';
    @endphp

    <section class="inventory-panel">
        <h2>Profit by outlet</h2>
        @if ($totals['uncosted_lines'] > 0)
            <p>{{ number_format($totals['uncosted_lines']) }} sale or return lines have no historical cost. Cost of goods, gross profit, and margin use only the lines with a recorded cost.</p>
        @endif
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr>
                    <th scope="col">Outlet</th><th scope="col">Net sales</th><th scope="col">Net sales with costs</th>
                    <th scope="col">Cost of goods</th><th scope="col">Gross profit</th><th scope="col">Gross margin</th>
                    <th scope="col">Lines without costs</th>
                </tr></thead>
                <tbody>
                    @forelse ($byOutlet as $id => $row)
                        <tr>
                            <th scope="row">{{ $locations[$id] ?? 'No outlet' }}</th>
                            @include('admin.operations.profit-values')
                        </tr>
                    @empty
                        <tr><td colspan="7">No completed sales or posted returns in this date range.</td></tr>
                    @endforelse
                </tbody>
                @if ($byOutlet)
                    <tfoot><tr>
                        <th scope="row">Total</th>
                        @include('admin.operations.profit-values', ['row' => $totals])
                    </tr></tfoot>
                @endif
            </table>
        </div>
    </section>
@endsection
