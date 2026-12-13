<div class="inventory-component pos-transaction-line" data-component-row>
    <label>Item
        <select name="lines[{{ $index }}][item]" required>
            <option value="">Select an item</option>
            @foreach ($products as $product)
                <option value="{{ $product->id }}" @selected(is_scalar($line['item'] ?? null) && (string) $line['item'] === (string) $product->id)>{{ $product->name }} · {{ $product->code }}</option>
            @endforeach
        </select>
    </label>
    <label>Quantity
        <input type="number" name="lines[{{ $index }}][quantity]" min="1" max="999999" required
            value="{{ is_scalar($line['quantity'] ?? null) ? $line['quantity'] : 1 }}">
    </label>
    @if (in_array($module['lines'], ['receipt', 'purchase'], true))
        <label>Unit cost (IDR)
            <input type="number" name="lines[{{ $index }}][cost]" min="0" max="999999999" required
                value="{{ is_scalar($line['cost'] ?? null) ? $line['cost'] : 0 }}">
        </label>
    @endif
    <button type="button" class="inventory-secondary" data-component-remove hidden>Remove</button>
</div>
