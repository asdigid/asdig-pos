@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'operation_status'])
    @if ($reports)
        <section class="inventory-panel" id="report-summary">
            <form action="{{ route('admin.reports') }}" class="inventory-inline" method="get">
                <label>From <input type="date" name="from" value="{{ $from }}" required></label>
                <label>To <input type="date" name="to" value="{{ $to }}" required></label>
                <label>Location
                    <select name="location">
                        <option value="">All locations</option>
                        @foreach ($locations as $option)
                            <option value="{{ $option->id }}" @selected((string) $location === (string) $option->id)>{{ $option->title }}</option>
                        @endforeach
                    </select>
                </label>
                <button>Apply filters</button>
                <a href="{{ route('admin.reports.profit', ['from' => $from, 'to' => $to, 'location' => $location]) }}">View gross profit</a>
                @if (auth()->user()->hasModulePermission('reports', 'export'))
                <a href="{{ route('admin.reports', ['from' => $from, 'to' => $to, 'location' => $location, 'export' => 'csv']) }}" download>Export summary CSV</a>
                <a href="{{ route('admin.reports', ['from' => $from, 'to' => $to, 'location' => $location, 'export' => 'transactions']) }}" download>Export transactions CSV</a>
                @endif
            </form>
            <p class="pos-muted">Date and location apply to the summary, chart, and CSV exports. Verified returns use the posting date and the original sale’s outlet. Net sales equal gross sales less verified returns, with tax included where charged.</p>
        </section>
    @else
        <div class="inventory-inline pos-dashboard-actions">
            <a class="inventory-button" href="{{ route('admin.sales.create') }}">Record sale</a>
            <a class="inventory-button" href="{{ route('admin.receiving.create') }}">Receive stock</a>
            <a href="{{ route('admin.reports') }}">View reports</a>
        </div>
    @endif

    <div data-admin-sales data-admin-overview>
        <div class="sales-table-region">
            <div class="sales-table-loader" data-sales-loader role="status" hidden><span class="sales-spinner" aria-hidden="true"></span>Refreshing totals and rows…</div>
            <div data-sales-table aria-busy="false">
                @fragment('overview-results')
                <div data-sales-results>
                    @if ($reports)
                        @include('admin.operations.report-summary-chart')
                    @else
                    <div class="pos-metrics">
                        @foreach ($metrics as $label => $value)
                            <div class="inventory-panel"><span>{{ $label }}</span><strong>{{ number_format($value, 0, ',', '.') }}</strong></div>
                        @endforeach
                        @unless ($reports)
                            <div class="inventory-panel"><span>Active customers</span><strong>{{ $customerCount }}</strong></div>
                        @endunless
                    </div>

                    @endif

                    @unless ($reports)
                    <div class="pos-overview-columns">
                        <section class="inventory-panel">
                            <h2 tabindex="-1" data-overview-sales-heading>Recent completed sales</h2>
                            <div class="inventory-table-wrap">
                                <table class="inventory-table">
                                    <thead><tr><th scope="col">Sale</th><th scope="col">Date</th><th scope="col">Total</th></tr></thead>
                                    <tbody>
                                        @forelse ($sales as $sale)
                                            <tr @class(['inventory-linked-row' => auth()->user()->hasModulePermission('sales', 'view')])>
                                    @if (auth()->user()->hasModulePermission('sales', 'view'))
                                        <th scope="row"><a class="inventory-row-link" data-sale-view aria-haspopup="dialog" href="{{ route('admin.sales.show', $sale) }}">{{ $sale->title }}</a></th>
                                    @else
                                        <th scope="row">{{ $sale->title }}</th>
                                    @endif
                                                <td>{{ $sale->occurred_on }}</td><td>Rp {{ number_format($sale->amount, 0, ',', '.') }}</td></tr>
                                        @empty
                                            <tr><td colspan="3">No completed sales for this period.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </section>
                        <section class="inventory-panel">
                            <h2 id="report-low-stock" tabindex="-1" data-overview-stock-heading>Low stock</h2>
                            <p class="pos-muted">Combined outlet and unassigned stock for items with {{ $threshold }} units or fewer.</p>
                            <div class="inventory-table-wrap">
                                <table class="inventory-table">
                                    <thead><tr><th scope="col">Item</th><th scope="col">On hand</th></tr></thead>
                                    <tbody>
                                        @forelse ($lowStock as $item)
                                            <tr @class(['inventory-linked-row' => auth()->user()->hasModulePermission('inventory.items', 'edit')])>
                                    @if (auth()->user()->hasModulePermission('inventory.items', 'edit'))
                                        <th scope="row"><a class="inventory-row-link" data-record-edit aria-haspopup="dialog" href="{{ route('admin.inventory.items.edit', $item) }}">{{ $item->name }}</a></th>
                                    @else
                                        <th scope="row">{{ $item->name }}</th>
                                    @endif
                                                <td>{{ \App\Operations\StockLedger::totalOnHand($item) }}</td></tr>
                                        @empty
                                            <tr><td colspan="2">No items at the low stock threshold.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    </div>
                    @endunless
                </div>
                @endfragment
            </div>
        </div>
        <p class="inventory-feedback" data-feedback-tone="error" data-sales-error role="alert" hidden></p>
        <p class="inventory-feedback" data-feedback-tone="success" data-record-status role="status" hidden></p>
        @include('admin.operations.row-dialog')
    </div>
@endsection
