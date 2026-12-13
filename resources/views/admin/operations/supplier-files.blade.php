@if (!empty($record->details['supplier_image']))
    <p>
        <img src="{{ route('admin.suppliers.file', [$record, 'image']) }}"
            alt="Supplier image" width="96" height="96" style="object-fit: contain">
    </p>
@endif
@if (!empty($record->details['supplier_files']))
    <ul>
        @foreach ($record->details['supplier_files'] as $index => $file)
            <li><a href="{{ route('admin.suppliers.file', [$record, $index]) }}">{{ $file['name'] }}</a></li>
        @endforeach
    </ul>
@endif
