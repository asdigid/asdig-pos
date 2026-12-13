@php
    $address = $location?->details['address'] ?? $store['address'];
    $phone = $location?->details['phone'] ?? $store['phone'];
@endphp
@if ($template['show_logo'] && ($path = $store['logo_path'] ?? null))
    @php
        $mime = match (pathinfo($path, PATHINFO_EXTENSION)) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => null,
        };
        $logo = $mime ? Illuminate\Support\Facades\Storage::disk('local')->get($path) : null;
    @endphp
    @if ($logo !== null)
        <img class="pos-receipt-logo" src="data:{{ $mime }};base64,{{ base64_encode($logo) }}" alt="Store logo">
    @endif
@endif
@if ($template['show_store_name'])
    <strong>{{ $store['store_name'] }}</strong>
    @if ($location && $location->title !== $store['store_name'])
        <p>{{ $location->title }}</p>
    @endif
@endif
@if ($template['show_address'] && filled($address))
    <p>{{ $address }}</p>
@endif
@if ($template['show_phone'] && filled($phone))
    <p>{{ $phone }}</p>
@endif
<h2>{{ $template['heading'] }}</h2>
@if ($template['show_header'] && filled($template['header']))
    <p>{{ $template['header'] }}</p>
@endif
