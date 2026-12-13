<section class="inventory-panel">
    <h2>Delivery progress</h2>
    @php
        $canReceive = in_array($record->status, ['issued', 'partial'], true)
            && \App\Auth\RolePermissions::adminRoute(auth()->user(), 'admin.purchase-orders.receive');
    @endphp
    <form method="post" action="{{ route('admin.purchase-orders.receive', $record) }}">
        @csrf
        <input type="hidden" name="token" value="{{ old('token', (string) Str::uuid()) }}">
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr><th scope="col">Item</th><th scope="col">Ordered</th><th scope="col">Received</th><th scope="col">Still due</th>@if ($canReceive)<th scope="col">Receive now</th>@endif</tr></thead>
                <tbody>
                    @foreach ($record->lines as $line)
                        @php
                            $received = $purchaseReceived[$line->inventory_record_id] ?? 0;
                            $due = $line->quantity - $received;
                        @endphp
                        <tr>
                            <th scope="row">{{ $line->name }}</th>
                            <td>{{ $line->quantity }}</td><td>{{ $received }}</td><td>{{ $due }}</td>
                            @if ($canReceive)
                                <td>
                                    @if ($due > 0)
                                        <input aria-label="Receive {{ $line->name }}" type="number" min="0" max="{{ $due }}" step="1"
                                            name="quantities[{{ $line->inventory_record_id }}]" value="{{ old('quantities.'.$line->inventory_record_id) }}">
                                    @else
                                        —
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($canReceive)
            <div class="inventory-inline">
                <label>Supplier delivery reference <input name="reference" maxlength="100" value="{{ old('reference') }}"></label>
                <button type="submit">Post receipt</button>
            </div>
        @endif
    </form>

    @if ($purchaseReceipts->isNotEmpty())
        <h3>Stock receipts</h3>
        <ul>
            @foreach ($purchaseReceipts as $receipt)
                <li>
                    @if (auth()->user()->hasModulePermission('receiving', 'view'))
                        <a href="{{ route('admin.receiving.show', $receipt) }}">{{ $receipt->reference }}</a>
                    @else
                        {{ $receipt->reference }}
                    @endif
                    · {{ $receipt->occurred_on }} · {{ Str::headline($receipt->status) }}
                </li>
            @endforeach
        </ul>
    @endif
</section>
