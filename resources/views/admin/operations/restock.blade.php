@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'restock_status'])
    @if ($outlet)
        <section class="inventory-panel">
            <form method="get" action="{{ route('admin.reports.restock') }}" class="inventory-inline">
                <label>Outlet
                    <select name="outlet">
                        @foreach ($outlets as $option)
                            <option value="{{ $option->id }}" @selected($outlet->id === $option->id)>{{ $option->title }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Item or SKU <input type="search" name="q" value="{{ $search }}" maxlength="150"></label>
                <label><input type="checkbox" name="all_items" value="1" @checked($allItems)> Include items never stocked at this outlet</label>
                <button type="submit">Apply filters</button>
            </form>
            <p>Shows items with {{ number_format($threshold) }} units on hand or fewer. Suggested restock brings projected stock up to {{ number_format($target) }} units per item.</p>
            @if (\App\Auth\RolePermissions::adminRoute(auth()->user(), 'admin.reports.restock.update'))
                <details>
                    <summary>Edit outlet targets</summary>
                    <form method="post" action="{{ route('admin.reports.restock.update') }}" class="inventory-inline">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="outlet" value="{{ $outlet->id }}">
                        <label>Reorder at or below <input type="number" name="threshold" min="0" max="999999999" value="{{ old('threshold', $threshold) }}" required></label>
                        <label>Stock target per item <input type="number" name="target" min="1" max="999999999" value="{{ old('target', $target) }}" required></label>
                        <button type="submit">Save outlet targets</button>
                    </form>
                </details>
            @endif
        </section>

        <section class="inventory-panel">
            <div class="inventory-inline">
                @if (auth()->user()->hasModulePermission('stock-transfers', 'view'))
                    <a href="{{ route('admin.stock-transfers') }}">Stock Transfers</a>
                @endif
                @if (auth()->user()->hasModulePermission('receiving', 'view'))
                    <a href="{{ route('admin.receiving') }}">Receiving</a>
                @endif
            </div>
            <div class="inventory-table-wrap">
                <table class="inventory-table">
                    <thead><tr><th scope="col">Item</th><th scope="col">SKU</th><th scope="col">On hand</th><th scope="col">Incoming transfers</th><th scope="col">Due from suppliers</th><th scope="col">Projected stock</th><th scope="col">Suggested restock</th></tr></thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <th scope="row">{{ $row['item']->name }}</th>
                                <td>{{ $row['item']->code }}</td>
                                <td>{{ number_format($row['onHand']) }}</td>
                                <td>{{ number_format($row['incoming']) }}</td>
                                <td>{{ number_format($row['onOrder']) }}</td>
                                <td>{{ number_format($row['projected']) }}</td>
                                <td>
                                    {{ number_format($row['suggested']) }}
                                    @if ($row['suggested'] > 0 && auth()->user()->hasModulePermission('purchase-orders', 'add'))
                                        <br><a href="{{ route('admin.purchase-orders.create', ['outlet' => $outlet->id, 'item' => $row['item']->id, 'quantity' => $row['suggested']]) }}">Start purchase order</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7">No low-stock items match these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $rows->links() }}
        </section>
    @else
        <section class="inventory-panel"><p>Add an active outlet to see restock suggestions.</p></section>
    @endif
@endsection
