@if (session('inventory_status'))
    <p class="inventory-feedback" role="status">{{ session('inventory_status') }}</p>
@endif
@if ($errors->any())
    <ul class="inventory-feedback errors" role="alert">
        @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif
