@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'operation_status'])
    <section class="inventory-panel" @if ($kind === 'sales') data-admin-sales @else data-admin-operation="{{ $module['singular'] }}" @endif>
        <div class="inventory-toolbar">
            <form class="inventory-inline sales-filters" action="{{ route($routeBase) }}" method="get">
                <input type="search" name="q" value="{{ $search }}" maxlength="150" aria-label="Search {{ strtolower($title) }}"
                    placeholder="{{ $kind === 'sales' ? 'Search all sales columns' : 'Name or reference' }}">
                <select name="status" aria-label="Filter by status">
                    <option value="">All statuses</option>
                    @foreach ($states as $state)
                        <option value="{{ $state }}" @selected($state === $status)>{{ Illuminate\Support\Str::headline($state) }}</option>
                    @endforeach
                </select>
                @if ($kind === 'sales')
                    <select name="location" aria-label="Filter by location">
                        <option value="">All locations</option>
                        <option value="unassigned" @selected($locationFilter === 'unassigned')>No location</option>
                        @foreach ($locations as $location)
                            <option value="{{ $location->id }}" @selected((string) $location->id === (string) $locationFilter)>{{ $location->title }}</option>
                        @endforeach
                    </select>
                    <label class="sales-date-filter">From <input type="date" name="from" value="{{ $from }}"></label>
                    <label class="sales-date-filter">To <input type="date" name="to" value="{{ $to }}"></label>
                @endif
                <button type="reset" class="inventory-secondary">Reset</button>
            </form>
            @if ($kind === 'sales' && auth()->user()->hasModulePermission('reports', 'view'))
                <a href="{{ route('admin.reports.payments', ['from' => $from, 'to' => $to, 'location' => is_numeric($locationFilter) ? $locationFilter : null]) }}">Payments report</a>
            @endif
            @if ($kind === 'supplier-invoices')
                <a href="{{ route('admin.invoices.suppliers.aging') }}">Payables Aging</a>
            @endif
            @if ($kind !== 'sales')
            @if (auth()->user()->hasModulePermission(substr($routeBase, 6), 'add'))
                <a class="inventory-button" href="{{ route("$routeBase.create") }}">Add {{ $module['singular'] }}</a>
            @endif
            @endif
        </div>

        <p class="inventory-feedback" data-feedback-tone="error" data-sales-error role="alert" hidden></p>
        <div class="sales-table-region">
            <div class="sales-table-loader" data-sales-loader role="status" hidden><span class="sales-spinner" aria-hidden="true"></span>Loading {{ strtolower($title) }}…</div>
            <div data-sales-table aria-busy="false">
                @fragment('sales-table')
                <div class="inventory-table-wrap" data-sales-results>
                    <table class="inventory-table">
                        <thead><tr>
                            <th scope="col">Name</th>
                            <th scope="col">Reference</th>
                            @if ($kind === 'sales') <th scope="col">Customer</th><th scope="col">Location</th> @endif
                            <th scope="col">{{ $module['date'] ?? 'Date added' }}</th>
                            <th scope="col">Status</th>
                            @if (isset($module['money']) || isset($module['lines'])) <th scope="col">Amount</th> @endif
                            @if ($kind === 'supplier-invoices') <th scope="col">Outstanding balance</th><th scope="col">Approval</th> @endif
                        </tr></thead>
                        <tbody>
                            @forelse ($records as $record)
                                @php($canEdit = $kind !== 'sales' && $isEditable($record))
                                <tr class="inventory-linked-row" @if ($kind === 'sales') data-sale-row @endif>
                                    <th scope="row">
                                        <a class="inventory-row-link" aria-haspopup="dialog"
                                            href="{{ route($canEdit ? "$routeBase.edit" : "$routeBase.show", $record) }}"
                                            @if ($canEdit) data-record-edit @else data-sale-view @endif>{{ $record->title }}</a>
                                        @if ($kind !== 'sales' && ($record->customer || $record->related))
                                            <small class="pos-muted">{{ $record->customer?->name ?? $record->related?->title }}</small>
                                        @endif
                                    </th>
                                    <td><small>{{ $record->reference }}</small></td>
                                    @if ($kind === 'sales')
                                        <td>{{ $record->customer?->name ?? 'Walk-in' }}</td>
                                        <td>{{ $record->location?->title ?? 'No location' }}</td>
                                    @endif
                                    <td>{{ $record->occurred_on }}</td>
                                    <td>
                                        {{ Illuminate\Support\Str::headline($record->status) }}
                                        @if ($kind === 'sales' && ($returnStatus = $record->saleReturnStatus()))
                                            <br><small>{{ $returnStatus }}</small>
                                        @endif
                                    </td>
                                    @if (isset($module['money']) || isset($module['lines'])) <td>Rp {{ number_format($record->amount, 0, ',', '.') }}</td> @endif
                                    @if ($kind === 'supplier-invoices')
                                        <td>Rp {{ number_format($record->balance, 0, ',', '.') }}</td>
                                        <td>{{ $invoiceApprovals[$record->id]['label'] }}</td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="{{ 4 + ($kind === 'sales' ? 2 : 0) + ($kind === 'supplier-invoices' ? 2 : 0) + ((isset($module['money']) || isset($module['lines'])) ? 1 : 0) }}">{{ $search !== '' || $status !== '' || $locationFilter !== '' ? 'No records match these filters.' : 'No records yet.' }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($records->previousPageUrl() || $records->nextPageUrl())
                    <nav class="inventory-inline inventory-pagination" aria-label="Pagination">
                        @if ($records->previousPageUrl()) <a href="{{ $records->previousPageUrl() }}">Previous</a> @endif
                        @if ($records->nextPageUrl()) <a href="{{ $records->nextPageUrl() }}">Next</a> @endif
                    </nav>
                @endif
                @endfragment
            </div>
        </div>
        <p class="inventory-feedback" data-feedback-tone="success" data-record-status role="status" hidden></p>
        @include('admin.operations.row-dialog')
    </section>
@endsection
