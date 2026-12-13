@php($receiptExampleDate = now('Asia/Jakarta')->startOfMonth()->addMonth())
<section class="inventory-panel inventory-form-panel receipt-template-panel" data-receipt-store-code="{{ $numbering['store_receipt_abbreviation'] }}">
    <h2>Receipt numbering</h2>
    <p>Store Code + Location Code + year and month (YYMM) + sequence (at least four digits). For example, <strong>ADJKUT-2611-0001</strong> combines AD and JKUT. Year and month follow Jakarta time.</p>
    <p>Set the Store Code in <a href="{{ route('admin.store-config') }}">Store</a> and each Location Code under <a href="{{ route('admin.locations') }}">Locations</a>.</p>
    <form method="post" action="{{ route('admin.receipt-template.numbering.update') }}">
        @csrf
        @method('PUT')
        <div class="inventory-fields store-config-fields store-config-field-column">
            @php($spec = config('operations.settings.store-config.receipt_sequence_mode'))
            @include('admin.operations.field', [
                'field' => 'receipt_sequence_mode',
                'spec' => $spec,
                'value' => $numbering['receipt_sequence_mode'],
                'choices' => $spec[4],
                'emptyLabel' => 'Use existing numbering settings',
            ])
        </div>
        <div data-outlet-receipt-preview="{{ $receiptExampleDate->format('ym') }}" data-receipt-prefix="{{ $numbering['sale_receipt_prefix'] }}">
            <p hidden data-receipt-preview-example>Without an outlet, if the count ends this month at 0042. <output></output></p>
        </div>
        @foreach ($locations as $location)
            <div data-outlet-receipt-preview="{{ $receiptExampleDate->format('ym') }}"
                data-location-abbreviation="{{ $location->details['abbreviation'] ?? '' }}"
                data-receipt-prefix="{{ $numbering['outlet_receipt_prefixes'][$location->id] ?? '' }}"
                data-receipt-sequence="{{ $numbering['outlet_receipt_sequences'][$location->id] ?? 'monthly' }}">
                <p hidden data-receipt-preview-example>{{ $location->title }}, if the count ends this month at 0042. <output></output></p>
            </div>
        @endforeach
        <div class="inventory-inline receipt-template-actions"><button type="submit">Save numbering</button></div>
    </form>
</section>
