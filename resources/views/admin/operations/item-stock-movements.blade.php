@extends('admin.page', ['title' => $mode === 'adjust' ? 'Adjust stock' : 'Stock history', 'sectionTitle' => 'Inventory', 'description' => $selected->name])

@section('workspace')
    <div data-item-movements>
    @include('admin.feedback', ['statusKey' => 'stock_count_status'])
        <section class="inventory-panel">
            <div class="inventory-inline" data-item-movement-heading>
                <strong>{{ $selected->name }}</strong>
                <span>{{ $selected->code }}</span>
                <a href="{{ route('admin.inventory.items') }}">Back to Items</a>
            </div>
            <form method="get" action="{{ route('admin.stock-counts') }}" class="inventory-inline">
                <input type="hidden" name="item" value="{{ $selected->id }}">
                <input type="hidden" name="movement" value="{{ $mode }}">
                <label>Location
                    <select name="location">
                        <option value="">Unassigned stock</option>
                        @foreach ($locations as $outlet)
                            <option value="{{ $outlet->id }}" @selected($location === $outlet->id)>{{ $outlet->title }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit">Apply location</button>
            </form>
            <p>Current quantity <strong>{{ $onHand }}</strong></p>
            @if ($mode === 'adjust')
                <form data-item-adjustment method="post" action="{{ route('admin.stock-counts.store') }}" class="inventory-inline">
                    @csrf
                    <input type="hidden" name="item" value="{{ $selected->id }}">
                    <input type="hidden" name="location" value="{{ $location }}">
                    <input type="hidden" name="expected" value="{{ $onHand }}">
                    <input type="hidden" name="movement" value="adjust">
                    <input type="hidden" name="token" value="{{ $token }}">
                    <label>Quantity change (+ or −)
                        <input name="delta" type="number" min="-999999999" max="999999999" step="1" required>
                    </label>
                    <label>Reason <input name="reason" maxlength="1000" required></label>
                    <p>New quantity <output data-item-quantity>{{ $onHand }}</output></p>
                    <button type="submit">Save adjustment</button>
                </form>
            @elseif (auth()->user()->hasModulePermission('stock-counts', 'add'))
                <a data-item-movement-heading href="{{ route('admin.stock-counts', ['item' => $selected->id, 'location' => $location, 'movement' => 'adjust']) }}">Adjust stock</a>
            @endif
        </section>

        @if ($mode === 'history')
        <section class="inventory-panel">
            <h2>Inventory movements</h2>
            <div class="inventory-table-wrap">
                <table class="inventory-table">
                    <thead><tr><th scope="col">Recorded at (WIB)</th><th scope="col">Employee</th><th scope="col">In / out</th><th scope="col">Movement</th><th scope="col">Reference / remarks</th></tr></thead>
                    <tbody>
                        @forelse ($history as $row)
                            <tr>
                                <td>{{ $row->created_at ? \Illuminate\Support\Carbon::parse($row->created_at, config('app.timezone'))->timezone(config('inventory.timezone'))->format('Y-m-d H:i') : '—' }}</td>
                                <td>{{ $row->employee ?? '—' }}</td>
                                <td>{{ sprintf('%+d', $row->value) }}</td>
                                <td>{{ \Illuminate\Support\Str::headline($row->action === 'stock' ? $row->kind : $row->action) }}</td>
                                <td>{{ $row->reference }} @if ($row->note)<br>{{ $row->note }}@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="5">No stock movements recorded at this location.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $history->links() }}
        </section>
        @endif
    </div>
@endsection
