<section class="inventory-panel inventory-form-panel">
    @isset($preferenceHeading)<h2>{{ $preferenceHeading }}</h2>@endisset
    <form action="{{ $action }}" method="post">
        @csrf
        @method('PUT')
        <div class="inventory-fields">
            @foreach ($preferenceFields as $field)
                @php($spec = config('operations.settings.store-config')[$field])
                @include('admin.operations.field', ['value' => $preferences[$field], 'choices' => $spec[4] ?? []])
            @endforeach
        </div>
        <div class="inventory-inline receipt-template-actions"><button type="submit">Save settings</button></div>
    </form>
</section>
