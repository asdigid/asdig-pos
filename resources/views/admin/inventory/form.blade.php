@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'inventory_status'])

    <section class="inventory-panel inventory-form-panel">
        <h2>{{ $record->exists ? 'Edit' : 'Add' }} {{ $definition['singular'] }}</h2>
        <form action="{{ route("admin.inventory.$kind.".($record->exists ? 'update' : 'store'), $record->exists ? [$record] : []) }}" method="post" data-record-modal-form>
            @csrf
            @if ($record->exists) @method('PUT') @endif
            <input type="hidden" name="inventory_form" value="1">
            @if ($kind === 'items' && $record->exists)
                <input type="hidden" name="stock_at_open" value="{{ is_scalar(old('stock_at_open', $record->details['stock'])) ? old('stock_at_open', $record->details['stock']) : '' }}">
            @endif

            @if ($kind === 'price-rules')
                <p><strong>Rule type</strong> · Simple discount</p>
            @endif
            <div class="inventory-fields">
                <label>{{ $kind === 'price-rules' ? 'Rule name' : 'Name' }}
                    <input name="name" value="{{ old('name', $record->name) }}" required maxlength="150">
                </label>

                @if ($definition['sellable'] ?? false)
                    <label>SKU or barcode
                        <input name="code" value="{{ old('code', $record->code) }}" required maxlength="96">
                    </label>
                    <label>Selling price (IDR)
                        <input type="number" name="price" value="{{ old('price', $record->price) }}" required min="0" step="1" max="999999999">
                    </label>
                @endif

                @foreach ($definition['fields'] as $field => $spec)
                    @php
                        [$label, $type, $rule] = $spec;
                        $value = old($field, $type === 'weekdays' && old('inventory_form') ? [] : ($record->details[$field] ?? match ($field) {
                            'enabled', 'show_code', 'show_price' => true,
                            'register_mode' => 'both',
                            'priority' => 0,
                            'width' => 50,
                            'height' => 30,
                            'stock', 'additional_price' => 0,
                            default => null,
                        }));
                    @endphp
                    @if ($type === 'weekdays')
                        <fieldset class="inventory-component-list">
                            <legend>{{ $label }}</legend>
                            <div class="inventory-inline">
                                @foreach ($definition['weekdays'] as $day => $caption)
                                    <label class="inventory-check">
                                        <input type="checkbox" name="{{ $field }}[]" value="{{ $day }}"
                                            @checked(in_array((string) $day, array_map('strval', array_filter((array) $value, 'is_scalar')), true))>
                                        {{ $caption }}
                                    </label>
                                @endforeach
                            </div>
                            <small>Leave all days unchecked to apply the rule every day.</small>
                        </fieldset>
                        @continue
                    @endif
                    <label @class(['inventory-check' => $type === 'checkbox'])>
                        @if ($type === 'checkbox')
                            <input type="hidden" name="{{ $field }}" value="0">
                            <input type="checkbox" name="{{ $field }}" value="1" @checked($value)>
                            <span>{{ $label }}</span>
                        @elseif ($type === 'select')
                            {{ $label }}
                            <select name="{{ $field }}" required>
                                @foreach ($spec[3] as $key => $option)
                                    <option value="{{ $key }}" @selected($key === $value)>{{ $option }}</option>
                                @endforeach
                            </select>
                        @elseif ($type === 'textarea')
                            {{ $label }}
                            <textarea name="{{ $field }}" rows="3" maxlength="2000">{{ is_scalar($value) ? $value : '' }}</textarea>
                        @else
                            {{ $label }}
                            <input type="{{ $type }}" name="{{ $field }}" value="{{ is_scalar($value) ? $value : '' }}"
                                @required(str_contains($rule, 'required')) @if($type === 'number') step="{{ in_array($field, ['tax_rate', 'value', 'discount_percent'], true) ? '0.01' : '1' }}" min="0" @if(in_array($field, ['tax_rate', 'discount_percent'], true)) max="100" @endif @endif>
                        @endif
                    </label>
                @endforeach

                @foreach ($definition['links'] ?? [] as $role => [$label, $types, $mode])
                    @php
                        $selected = $selections->get($role, collect());
                    @endphp
                    @if ($mode === 'quantity')
                        @php
                            $components = old($role, $selected->map(fn ($item) => ['item' => $item->id, 'quantity' => $item->pivot->quantity])->values()->all());
                        @endphp
                        <fieldset class="inventory-component-list" data-inventory-components>
                            <legend>{{ $label }}</legend>
                            @if ($options[$role]->isEmpty())
                                <p><a href="{{ route('admin.inventory.items.create') }}">Add an item</a> before creating a kit.</p>
                            @else
                                <div data-component-rows>
                                    @foreach (is_array($components) && $components ? $components : [[]] as $component)
                                        @include('admin.inventory.component-row', ['index' => $loop->index, 'component' => is_array($component) ? $component : []])
                                    @endforeach
                                </div>
                                <template data-component-template>
                                    @include('admin.inventory.component-row', ['index' => 'INDEX', 'component' => []])
                                </template>
                                <button type="button" class="inventory-secondary" data-component-add hidden>Add component</button>
                            @endif
                        </fieldset>
                    @elseif ($mode === 'multiple')
                        @php
                            $value = old('inventory_form') ? old($role, []) : $selected->pluck('id')->all();
                            $ids = array_map('strval', array_filter((array) $value, 'is_scalar'));
                        @endphp
                        <label>{{ $label }}
                            <select name="{{ $role }}[]" multiple size="{{ min(6, max(2, $options[$role]->count())) }}">
                                @foreach ($options[$role] as $option)
                                    <option value="{{ $option->id }}" @selected(in_array((string) $option->id, $ids, true))>{{ $types === ['categories'] ? $categoryPaths->get($option->id, $option->name) : $option->name }}{{ $option->code ? ' · '.$option->code : '' }}</option>
                                @endforeach
                            </select>
                        </label>
                    @else
                        @php
                            $id = old($role, $selected->first()?->id);
                        @endphp
                        <label>{{ $label }}
                            <select name="{{ $role }}">
                                <option value="">{{ $role === 'parent_category' ? 'None (top-level category)' : 'None' }}</option>
                                @foreach ($options[$role] as $option)
                                    <option value="{{ $option->id }}" @selected(is_scalar($id) && (string) $id === (string) $option->id)>{{ $types === ['categories'] ? $categoryPaths->get($option->id, $option->name) : $option->name }}{{ $role === 'category' && $categoryParents->has($option->id) ? ' (current parent category)' : '' }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                @endforeach
            </div>

            <div class="inventory-inline">
                <button type="submit">Save {{ $definition['singular'] }}</button>
                <a href="{{ route("admin.inventory.$kind") }}" data-record-edit-cancel>Cancel</a>
            </div>
        </form>

        @if ($record->exists && auth()->user()->hasModulePermission("inventory.$kind", 'delete'))
            <details class="inventory-delete">
                <summary>Delete {{ $definition['singular'] }}</summary>
                <form action="{{ route("admin.inventory.$kind.destroy", $record) }}" method="post">
                    @csrf
                    @method('DELETE')
                    <p>Delete {{ $record->name }} from Inventory?</p>
                    <button type="submit" class="inventory-danger">Confirm delete</button>
                </form>
            </details>
        @endif
    </section>
@endsection
