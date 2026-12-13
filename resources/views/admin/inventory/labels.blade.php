@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'inventory_status'])
    <section class="inventory-panel inventory-no-print">
        <h2>{{ $design->name }}</h2>
        <form class="inventory-inline" method="get">
            <label>Product or kit
                <select name="product" required>
                    <option value="">Select a product</option>
                    @foreach ($products as $option)
                        <option value="{{ $option->id }}" @selected($product?->id === $option->id)>{{ $option->name }} · {{ $option->code }}</option>
                    @endforeach
                </select>
            </label>
            <label>Copies
                <input type="number" name="copies" value="{{ $copies }}" min="1" max="100" required>
            </label>
            <button type="submit">Preview</button>
            @if ($product && (! $design->details['show_barcode'] || $barcode))
                <button type="button" class="inventory-secondary" data-print-labels>Print</button>
            @endif
        </form>

        @if ($product && $design->details['show_barcode'] && ! $barcode)
            <p role="alert">This code cannot be printed as a Code 39 barcode on the selected label. Use a wider design or turn off the scannable barcode.</p>
        @endif
    </section>

    @if ($product && (! $design->details['show_barcode'] || $barcode))
        <section class="inventory-label-sheet" aria-label="Label preview">
            @for ($copy = 0; $copy < $copies; $copy++)
                <div class="inventory-label" style="--label-width: {{ (int) $design->details['width'] }}mm; --label-height: {{ (int) $design->details['height'] }}mm">
                    <strong>{{ $product->name }}</strong>
                    @if ($barcode)
                        <svg viewBox="0 0 {{ $barcode['width'] }} 35" role="img" aria-label="Barcode for {{ $product->code }}" preserveAspectRatio="none">
                            @foreach ($barcode['bars'] as [$x, $width])
                                <rect x="{{ $x }}" width="{{ $width }}" height="35" fill="black"></rect>
                            @endforeach
                        </svg>
                    @endif
                    @if ($design->details['show_code']) <span>{{ $product->code }}</span> @endif
                    @if ($design->details['show_price']) <span>Rp {{ number_format($quote['price'], 0, ',', '.') }}</span> @endif
                </div>
            @endfor
        </section>
    @endif
@endsection
