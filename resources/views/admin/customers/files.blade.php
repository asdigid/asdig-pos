@if (!empty($customer->profile['image']))
    <p>
        <img src="{{ route('admin.customers.customers.file', [$customer, 'image']) }}"
            alt="Customer image" width="96" height="96" style="object-fit: contain">
    </p>
@endif
@if (!empty($customer->profile['files']))
    <ul>
        @foreach ($customer->profile['files'] as $index => $file)
            <li><a href="{{ route('admin.customers.customers.file', [$customer, $index]) }}">{{ $file['name'] }}</a></li>
        @endforeach
    </ul>
@endif
