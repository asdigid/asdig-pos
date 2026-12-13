@extends('admin.page')

@section('workspace')
    <section class="inventory-panel">
        <form action="{{ route('admin.reports.inventory') }}" method="get" class="inventory-inline">
            <label>Location
                <select name="location">
                    <option value="">All locations</option>
                    <option value="unassigned" @selected($location === 'unassigned')>Unassigned stock</option>
                    @foreach ($locations as $outlet)
                        <option value="{{ $outlet->id }}" @selected((string) $location === (string) $outlet->id)>{{ $outlet->title }}</option>
                    @endforeach
                </select>
            </label>
            <label><input type="checkbox" name="low" value="1" @checked($lowOnly)> Low stock only</label>
            <button type="submit">Apply filters</button>
        </form>
        <p class="pos-muted">Low stock threshold: {{ $threshold }} units.</p>
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr><th scope="col">Item</th><th scope="col">SKU</th><th scope="col">On hand</th><th scope="col">Stock status</th></tr></thead>
                <tbody>
                    @forelse ($items as $item)
                        @php($quantity = $onHand($item))
                        <tr>
                            <th scope="row">{{ $item->name }}</th>
                            <td>{{ $item->code }}</td>
                            <td>{{ number_format($quantity, 0, ',', '.') }}</td>
                            <td>{{ $quantity <= $threshold ? 'Low stock' : 'In stock' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">No items match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($items->previousPageUrl() || $items->nextPageUrl())
            <nav class="inventory-inline" aria-label="Inventory report pagination">
                @if ($items->previousPageUrl()) <a href="{{ $items->previousPageUrl() }}">Previous</a> @endif
                @if ($items->nextPageUrl()) <a href="{{ $items->nextPageUrl() }}">Next</a> @endif
            </nav>
        @endif
    </section>
@endsection
