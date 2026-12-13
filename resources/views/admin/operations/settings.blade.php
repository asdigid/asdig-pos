@extends('admin.page')

@section('workspace')
    @if (in_array($section, ['payments', 'taxes'], true))
        @include('admin.feedback', ['statusKey' => 'operation_status'])
        @include('admin.operations.preference-form', [
            'action' => route("admin.store-config.$section.update"),
            'preferences' => $values,
            'preferenceFields' => collect($sections)->flatten()->all(),
        ])
    @elseif ($key === 'store-config')
        @include('admin.operations.store-config')
    @elseif ($key === 'receipt-template')
        @include('admin.feedback', ['statusKey' => 'operation_status'])
        <section class="inventory-panel inventory-form-panel receipt-template-panel">
            <form action="{{ route('admin.receipt-template.update') }}" method="post">
                @csrf
                @method('PUT')
                <div class="inventory-fields store-config-fields">
                    @foreach ($fields as $field => $spec)
                        @include('admin.operations.field', ['value' => $values[$field], 'choices' => $spec[4] ?? []])
                    @endforeach
                </div>
                <div class="inventory-inline receipt-template-actions"><button type="submit">Save settings</button></div>
            </form>
        </section>
        @if (\App\Auth\RolePermissions::adminRoute(auth()->user(), 'admin.receipt-template.delivery.update'))
            @include('admin.operations.preference-form', [
                'action' => route('admin.receipt-template.delivery.update'),
                'preferences' => $store,
                'preferenceFields' => collect(config('operations.store_sections.delivery'))->flatten()->all(),
                'preferenceHeading' => 'Receipt delivery',
            ])
        @endif
        @include('admin.operations.receipt-numbering', ['numbering' => $store])
        <section class="inventory-panel inventory-form-panel receipt-template-panel">
            <h2>Saved template preview</h2>
            @php
                $sampleItems = [
                    ['Nasi Goreng', 1, 25000],
                    ['Mie Goreng', 2, 23000],
                    ['Chicken Satay', 1, 28000],
                    ['Iced Tea', 2, 7000],
                    ['Iced Coffee', 1, 18000],
                    ['Mineral Water', 1, 5000],
                ];
                $sampleTotal = array_sum(array_map(fn ($item) => $item[1] * $item[2], $sampleItems));
            @endphp
            <div class="pos-receipt receipt-template-preview" data-paper-width="{{ (int) $values['width'] }}" style="--receipt-width: {{ (int) $values['width'] }}mm">
                @include('register.receipt-heading', ['template' => $values, 'location' => null])
                <table class="pos-receipt-table">
                    <thead><tr><th scope="col" class="pos-receipt-qty">Qty</th><th scope="col">Item</th><th scope="col" class="pos-receipt-price">Price</th></tr></thead>
                    <tbody>
                        @foreach ($sampleItems as [$name, $quantity, $price])
                            <tr><td class="pos-receipt-qty">{{ $quantity }}</td><td>{{ $name }}</td><td><x-receipt-money :amount="$quantity * $price" /></td></tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr class="pos-receipt-total"><th colspan="2" scope="row">Total</th><td><x-receipt-money :amount="$sampleTotal" /></td></tr></tfoot>
                </table>
                @if ($values['show_customer']) <p>Customer · Sample customer</p> @endif
                @if ($values['show_payment']) <p>Payment · Cash</p> @endif
                @if ($values['show_footer'] && filled($values['footer'])) <p>{{ $values['footer'] }}</p> @endif
            </div>
        </section>
    @endif
@endsection
