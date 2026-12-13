<span class="register-layout-sample" data-preview-layout="{{ $sampleLayout }}"
    data-pos-theme="{{ $values['register_theme'] }}" data-pos-appearance="{{ $values['register_appearance'] }}" aria-hidden="true">
    <span class="register-layout-sample-header">{{ $sampleMode }} register</span>
    <span class="register-layout-sample-body">
        <span class="register-layout-sample-catalog">
            <b>Products</b>
            <span class="register-layout-sample-search">Search products</span>
            <span class="register-layout-sample-products">
                <span class="register-layout-sample-categories"><span></span><span></span><span></span></span>
                <span class="register-layout-sample-grid"><span></span><span></span><span></span><span></span><span></span><span></span></span>
            </span>
            @if ((string) $sampleLayout === '1')
                @include('admin.operations.register-layout-items')
            @endif
        </span>
        <span class="register-layout-sample-order">
            <b>Order summary</b>
            <span>Customer</span>
            @if ($sampleMode === 'Café') <span>Service and table</span> @endif
            @if ((string) $sampleLayout === '2')
                @include('admin.operations.register-layout-items')
            @endif
            <span class="register-layout-sample-payment">Review payment</span>
        </span>
    </span>
</span>
