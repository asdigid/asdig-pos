@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'inventory_status'])
    <section class="inventory-panel">
        <form class="inventory-inline" action="{{ route('admin.inventory.price-check') }}">
            <label class="inventory-search-label">SKU, barcode, or product name
                <input name="q" type="search" value="{{ $query }}" maxlength="150" autofocus required>
            </label>
            <button type="submit">Check price</button>
        </form>

        @if ($query !== '')
            <div class="inventory-table-wrap">
                <table class="inventory-table">
                    <thead><tr><th scope="col">Product</th><th scope="col">SKU or barcode</th><th scope="col">Base price</th><th scope="col">Current price</th><th scope="col">Applied rule</th></tr></thead>
                    <tbody>
                        @forelse ($results as ['product' => $product, 'quote' => $quote])
                            <tr>
                                <th scope="row">{{ $product->name }}</th>
                                <td>{{ $product->code }}</td>
                                <td>Rp {{ number_format($quote['base'], 0, ',', '.') }}</td>
                                <td>Rp {{ number_format($quote['price'], 0, ',', '.') }}</td>
                                <td>{{ $quote['rule'] ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5">No products match this search.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
