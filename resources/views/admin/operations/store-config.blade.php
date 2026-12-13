<div class="store-config">
    @include('admin.feedback', ['statusKey' => 'operation_status'])
    <form class="store-config-form" action="{{ route('admin.store-config.update') }}" method="post" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        <input type="hidden" name="store_section" value="{{ $section }}">
        <div class="store-config-sections">
            @foreach ($sections as $heading => $sectionFields)
                @php($headingId = 'store-config-'.Str::slug($heading))
                <section class="inventory-panel store-config-section" role="group" aria-labelledby="{{ $headingId }}">
                    <h2 class="store-config-heading" id="{{ $headingId }}">{{ $heading }}</h2>
                    <div @class(['store-config-columns' => count($sectionFields) > 1])>
                        @foreach ($sectionFields as $columnFields)
                            <div @class(['store-config-fields', 'store-config-field-column' => count($sectionFields) > 1])>
                                @foreach ($columnFields as $field)
                                    @include('admin.operations.field', [
                                        'spec' => $fields[$field],
                                        'value' => $field === 'cafe_serving_numbers' ? (int) (bool) $values[$field] : $values[$field],
                                        'choices' => $field === 'default_location'
                                            ? $locations->where('status', 'active')->pluck('title', 'id')
                                            : ($fields[$field][4] ?? []),
                                    ])
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                    @if ($heading === 'Store details')
                        <div class="store-logo-setting">
                            <label for="store-logo">Store or company logo</label>
                            @if (! empty($values['logo_path']))
                                <img src="{{ route('admin.store-config.logo', ['v' => basename($values['logo_path'])]) }}" alt="Current store logo">
                            @endif
                            <input id="store-logo" name="store_logo" type="file" accept="image/png,image/jpeg,image/webp" aria-describedby="store-logo-help">
                            <small id="store-logo-help">PNG, JPEG or WebP, up to 4 MB.</small>
                            @if (! empty($values['logo_path']))
                                <label class="inventory-check"><input type="checkbox" name="remove_store_logo" value="1" @checked(old('remove_store_logo'))> Remove current logo</label>
                            @endif
                        </div>
                    @endif
                    @if ($heading === 'Register display')
                        @include('admin.operations.register-layout-picker')
                    @endif
                </section>
            @endforeach
        </div>
        <div class="store-config-actions">
            <button type="submit">Save settings</button>
        </div>
    </form>
</div>
