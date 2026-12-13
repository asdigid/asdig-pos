@php
    [$label, $type, $rules] = $spec;
    $value = old($field, $value);
    $required = str_contains($rules, 'required');
@endphp

<label @class(['inventory-check' => $type === 'checkbox'])>
    @if ($type === 'checkbox')
        <input type="hidden" name="{{ $field }}" value="0">
        <input type="checkbox" name="{{ $field }}" value="1" @checked($value)>
        <span>{{ $label }}</span>
    @elseif ($type === 'select' || $type === 'location')
        {{ $label }}
        <select name="{{ $field }}" @required($required)>
            @if (! $required) <option value="">{{ $emptyLabel ?? 'None' }}</option> @endif
            @foreach ($choices as $key => $option)
                <option value="{{ $key }}" @selected(is_scalar($value) && (string) $key === (string) $value)>{{ $option }}</option>
            @endforeach
        </select>
    @elseif ($type === 'textarea')
        {{ $label }}
        <textarea name="{{ $field }}" rows="4" @required($required)>{{ is_scalar($value) ? $value : '' }}</textarea>
    @else
        {{ $label }}
        <input name="{{ $field }}" type="{{ $type === 'decimal' ? 'number' : $type }}" value="{{ is_scalar($value) ? $value : '' }}" @required($required)
            @if ($type === 'number') step="1" min="0" @elseif ($type === 'decimal') step="0.01" min="0" max="100" @endif>
    @endif
</label>
