@if (session($statusKey))
    <p class="inventory-feedback" data-feedback-tone="{{ session($statusKey.'_tone', 'success') }}" role="status">{{ session($statusKey) }}</p>
@endif
@if ($errors->any())
    <ul class="inventory-feedback" data-feedback-tone="error" role="alert">
        @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif
