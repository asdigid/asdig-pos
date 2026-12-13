@extends('admin.page')

@section('workspace')
    @php
        $mayEdit = auth()->user()->hasModulePermission('customers.customers', 'edit');
    @endphp
    @include('admin.feedback', ['statusKey' => 'customer_status'])
    <section class="inventory-panel" data-admin-customers>
        <div class="inventory-toolbar">
            <form class="inventory-inline sales-filters" action="{{ route('admin.customers.customers') }}" method="get">
                <input type="search" name="q" value="{{ $search }}" maxlength="150" aria-label="Search customers" placeholder="Name, email, phone, or company">
                <select name="status" aria-label="Customer status">
                    <option value="active" @selected($status === 'active')>Active customers</option>
                    <option value="archived" @selected($status === 'archived')>Archived customers</option>
                </select>
                <button type="reset" class="inventory-secondary">Reset</button>
            </form>
            @if (auth()->user()->hasModulePermission('customers.customers', 'add'))
            <a class="inventory-button" href="{{ route('admin.customers.customers.create') }}">Add customer</a>
            @endif
        </div>

        <p class="inventory-feedback" data-feedback-tone="error" data-sales-error role="alert" hidden></p>
        <div class="sales-table-region">
            <div class="sales-table-loader" data-sales-loader role="status" hidden><span class="sales-spinner" aria-hidden="true"></span>Loading customers…</div>
            <div data-sales-table aria-busy="false">
        @fragment('customers-table')
        <div class="inventory-table-wrap" data-sales-results>
            <table class="inventory-table">
                <thead><tr>
                    <th scope="col">Name</th>
                    <th scope="col">Company</th>
                    <th scope="col">Email</th>
                    <th scope="col">Phone</th>
                    <th scope="col">Points</th>
                    <th scope="col">Store credit</th>
                    <th scope="col">Account</th>
                    @if ($status === 'archived') <th scope="col">Actions</th> @endif
                </tr></thead>
                <tbody>
                    @forelse ($customers as $customer)
                        <tr @class(['inventory-linked-row' => ! $customer->trashed() && $mayEdit])>
                            <th scope="row">
                                @if ($customer->trashed() || ! $mayEdit)
                                    <a href="{{ route('admin.customers.customers.show', $customer) }}">{{ $customer->name }}</a>
                                @else
                                    <a class="inventory-row-link" data-record-edit aria-haspopup="dialog" href="{{ route('admin.customers.customers.edit', $customer) }}">{{ $customer->name }}</a>
                                @endif
                            </th>
                            <td>{{ $customer->company ?? '—' }}</td>
                            <td>{{ $customer->email ?? '—' }}</td>
                            <td>{{ $customer->phone ?? '—' }}</td>
                            <td>{{ number_format($customer->loyalty_points) }}</td>
                            <td>Rp {{ number_format($customer->store_credit, 0, ',', '.') }}</td>
                            <td><a href="{{ route('admin.customers.customers.show', $customer) }}#customer-account">History</a></td>
                            @if ($customer->trashed())
                                <td>
                                    @if ($mayEdit)
                                    <form action="{{ route('admin.customers.customers.restore', $customer) }}" method="post">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="inventory-secondary">Restore</button>
                                    </form>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $status === 'archived' ? 8 : 7 }}">{{ $search !== '' ? 'No customers match this search.' : ($status === 'archived' ? 'No archived customers.' : 'No active customers yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($customers->previousPageUrl() || $customers->nextPageUrl())
            <nav class="inventory-inline inventory-pagination" aria-label="Pagination">
                @if ($customers->previousPageUrl()) <a href="{{ $customers->previousPageUrl() }}">Previous</a> @endif
                @if ($customers->nextPageUrl()) <a href="{{ $customers->nextPageUrl() }}">Next</a> @endif
            </nav>
        @endif
        @endfragment
            </div>
        </div>
        <p class="inventory-feedback" data-feedback-tone="success" data-record-status role="status" hidden></p>
        @include('admin.operations.row-dialog')
    </section>
@endsection
