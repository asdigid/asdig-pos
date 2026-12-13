<div class="inventory-component" data-component-row>
    <label>Item
        <select name="{{ $role }}[{{ $index }}][item]" required>
            <option value="">Select an item</option>
            @foreach ($options[$role] as $option)
                <option value="{{ $option->id }}" @selected(is_scalar($component['item'] ?? null) && (string) $component['item'] === (string) $option->id)>{{ $option->name }} · {{ $option->code }}</option>
            @endforeach
        </select>
    </label>
    <label>Quantity
        <input type="number" name="{{ $role }}[{{ $index }}][quantity]" min="1" max="999999" required
            value="{{ is_scalar($component['quantity'] ?? null) ? $component['quantity'] : 1 }}">
    </label>
    <button type="button" class="inventory-secondary" data-component-remove hidden>Remove</button>
</div>
