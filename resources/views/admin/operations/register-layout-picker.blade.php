<div class="register-layout-pickers" data-layout-pickers data-preview-url="{{ route('register.layout-preview') }}">
    @foreach (['register_retail_layout' => 'Retail', 'register_cafe_layout' => 'Café'] as $field => $mode)
        @php($selected = (string) old($field, $values[$field]))
        <fieldset class="register-layout-picker" data-layout-picker data-mode="{{ $mode }}">
            <legend>{{ $mode }} default layout</legend>
            <input type="hidden" name="{{ $field }}" value="{{ $selected }}">
            <div class="register-layout-thumbnails">
                @foreach ($fields[$field][4] as $layout => $label)
                    <button type="button" class="inventory-secondary register-layout-thumbnail"
                        aria-label="Preview {{ $mode }} {{ $label }}" aria-haspopup="dialog"
                        data-layout-choice="{{ $layout }}" data-layout-label="{{ $label }}"
                        data-selected="{{ $selected === (string) $layout ? 'true' : 'false' }}">
                        @include('admin.operations.register-layout-sample', ['sampleLayout' => $layout, 'sampleMode' => $mode])
                        <span class="register-layout-caption">
                            {{ $label }}
                            <span data-layout-selected @if ($selected !== (string) $layout) hidden @endif>Selected</span>
                        </span>
                        <span class="register-layout-note">{{ (string) $layout === '1' ? 'Cart below product search' : 'Cart in order summary' }}</span>
                    </button>
                @endforeach
            </div>
        </fieldset>
    @endforeach

    <dialog class="inventory-panel register-layout-dialog" data-layout-dialog aria-labelledby="register-layout-dialog-title">
        <h2 id="register-layout-dialog-title"></h2>
        <p data-layout-description></p>
        <p>Try the catalog and cart here. Preview orders are never saved.</p>
        <iframe class="register-layout-frame" data-layout-preview title="Live register preview" sandbox="allow-scripts allow-same-origin"></iframe>
        <div class="inventory-inline appearance-dialog-actions">
            <button type="button" class="inventory-secondary" data-layout-cancel>Cancel</button>
            <button type="button" data-layout-use>Use layout</button>
        </div>
    </dialog>
</div>
