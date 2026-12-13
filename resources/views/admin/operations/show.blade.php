@extends('admin.page')

@section('workspace')
    @fragment('sale-detail')
    <div @if ($inModal) data-sale-detail-result @endif>
    @include('admin.feedback', ['statusKey' => 'operation_status'])
    <section class="inventory-panel">
        <div class="inventory-toolbar">
            <h2>{{ $record->title }}</h2>
            <div class="inventory-inline">
                @unless ($inModal) <a href="{{ route($routeBase) }}">Back to {{ strtolower($title) }}</a> @endunless
                @if ($editable) <a class="inventory-button" href="{{ route("$routeBase.edit", $record) }}" @if ($inModal) data-record-edit @endif>Edit</a> @endif
                @if ($kind === 'sales') <a class="inventory-button" href="{{ route('admin.sales.receipt', $record) }}" @if ($inModal) data-sale-receipt aria-haspopup="dialog" @endif>Receipt</a> @endif
            </div>
        </div>
        <dl class="inventory-fields customer-details">
            <div><dt>{{ $kind === 'gift-cards' ? 'Gift card code' : 'Reference' }}</dt><dd>{{ $record->reference }}</dd></div>
            <div><dt>Status</dt><dd>{{ Illuminate\Support\Str::headline($record->status) }}</dd></div>
            <div><dt>{{ $module['date'] ?? 'Date added' }}</dt><dd>{{ $record->occurred_on }}</dd></div>
            @if ($record->customer)
                <div><dt>Customer</dt><dd><a href="{{ route('admin.customers.customers.show', $record->customer) }}">{{ $record->customer->name }}</a></dd></div>
            @endif
            @if ($record->related) <div><dt>{{ $module['related'][0] ?? 'Related transaction' }}</dt><dd>{{ $record->related->title }}</dd></div> @endif
            @if ($record->location) <div><dt>Location</dt><dd>{{ $record->location->title }}</dd></div> @endif
            @if ($record->user && $kind === 'employees')
                <div><dt>Login email</dt><dd>{{ $record->user->email }}</dd></div>
                <div><dt>Access role</dt><dd>{{ $record->user->roleName() }}</dd></div>
            @endif
            @if ($record->user && $kind === 'sales')
                <div><dt>Cashier</dt><dd>{{ $record->user->name }}</dd></div>
                <div><dt>Register mode</dt><dd>{{ ($record->details['mode'] ?? null) === 'cafe' ? 'Café' : 'Retail' }}</dd></div>
                @if ($record->details['price_tier'] ?? null)
                    <div><dt>Price tier</dt><dd>{{ $record->details['price_tier']['name'] }}</dd></div>
                @endif
                @if ($record->details['table'] ?? null)
                    <div><dt>Table</dt><dd>{{ $record->details['table'] }}{{ $record->details['table_group'] ?? '' }}</dd></div>
                @endif
            @endif
            @if (isset($module['money']) || isset($module['lines']))
                <div><dt>{{ $module['money'] ?? 'Total (IDR)' }}</dt><dd>Rp {{ number_format($record->amount, 0, ',', '.') }}</dd></div>
            @endif
            @if ($kind === 'gift-cards' || $isInvoice)
                <div><dt>Balance (IDR)</dt><dd>Rp {{ number_format($record->balance, 0, ',', '.') }}</dd></div>
            @endif
            @foreach ($module['fields'] ?? [] as $field => $spec)
                @continue($kind === 'roles' && $field === 'manage_register_stock')
                @php
                    $value = $record->details[$field] ?? null;
                @endphp
                <div><dt>{{ $spec[0] }}</dt><dd>{{ $spec[3][$value] ?? ($value ?: '—') }}</dd></div>
            @endforeach
            @if ($record->kind === 'sales' && isset($record->details['qris_reference']))
                <div><dt>QRIS reference</dt><dd>{{ $record->details['qris_reference'] }}</dd></div>
            @endif
            @if ($record->kind === 'sales' && ($record->details['transfer_reference'] ?? $record->details['transfer_bank'] ?? null))
                <div><dt>Transfer reference</dt><dd>{{ $record->details['transfer_reference'] ?? '—' }}</dd></div>
                @if (!empty($record->details['transfer_bank'])) <div><dt>Receiving bank</dt><dd>{{ $record->details['transfer_bank'] }}</dd></div> @endif
            @endif
            @if ($record->kind === 'sales' && ($record->details['card_reference'] ?? $record->details['card_provider'] ?? $record->details['card_network'] ?? null))
                <div><dt>Terminal transaction reference</dt><dd>{{ $record->details['card_reference'] ?? '—' }}</dd></div>
                @if (!empty($record->details['card_provider'])) <div><dt>Terminal bank / provider</dt><dd>{{ $record->details['card_provider'] }}</dd></div> @endif
                @if (!empty($record->details['card_network'])) <div><dt>Card network</dt><dd>{{ $record->details['card_network'] }}</dd></div> @endif
            @endif
            @if ($kind === 'suppliers' && (!empty($record->details['supplier_image']) || !empty($record->details['supplier_files'])))
                <div><dt>Image and attachments</dt><dd>@include('admin.operations.supplier-files')</dd></div>
            @endif
            @if ($record->details['notes'] ?? null) <div><dt>Internal notes</dt><dd>{{ $record->details['notes'] }}</dd></div> @endif
        </dl>

        @if ($kind === 'sales')
            @if ($approvalId = $record->details['sales_approval_id'] ?? null)
                <p>Sales approval #{{ $approvalId }}</p>
            @endif
            <h3>Payment breakdown</h3>
            <dl class="inventory-fields">
                @forelse (\App\Operations\SalePayments::breakdown($record) as $method => $amount)
                    <div><dt>{{ \App\Operations\SalePayments::LABELS[$method] }}</dt><dd>Rp {{ number_format($amount, 0, ',', '.') }}</dd></div>
                @empty
                    <div><dt>Recorded amount</dt><dd>Rp 0</dd></div>
                @endforelse
            </dl>
            @if ($record->postedReturns->isNotEmpty())
                @php
                    $returned = $record->postedReturns->sum('amount');
                @endphp
                <h3>{{ $record->saleReturnStatus() }}</h3>
                <dl class="inventory-fields">
                    <div><dt>Returned value</dt><dd>Rp {{ number_format($returned, 0, ',', '.') }}</dd></div>
                    <div><dt>Net sale after returns</dt><dd>Rp {{ number_format($record->amount - $returned, 0, ',', '.') }}</dd></div>
                </dl>
                <ul>
                    @foreach ($record->postedReturns as $return)
                        <li>
                            @if (\App\Auth\RolePermissions::adminRoute(auth()->user(), 'admin.register-returns.show'))
                                <a href="{{ route('admin.register-returns.show', $return) }}">{{ $return->reference }}</a>
                            @else
                                {{ $return->reference }}
                            @endif
                            · {{ $return->occurred_on }} · Rp {{ number_format($return->amount, 0, ',', '.') }}
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif

        @if ($record->lines->isNotEmpty())
            <div class="inventory-table-wrap">
                <table class="inventory-table">
                    <thead><tr><th scope="col">Item</th><th scope="col">Quantity</th><th scope="col">Unit price</th><th scope="col">Line total</th></tr></thead>
                    <tbody>
                        @foreach ($record->lines as $line)
                            <tr><th scope="row">
                                    {{ $line->name }}
                                    @foreach ($record->details['line_modifiers'][$line->id] ?? [] as $modifier)
                                        <small class="pos-muted">+ {{ $modifier }}</small>
                                    @endforeach
                                </th><td>{{ $line->quantity }}</td>
                                <td>Rp {{ number_format($line->unit_price, 0, ',', '.') }}</td>
                                <td>Rp {{ number_format($line->quantity * $line->unit_price, 0, ',', '.') }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if ($kind === 'supplier-invoices')
        @include('admin.operations.supplier-invoice-match')
    @endif

    @if ($kind === 'purchase-orders')
        @include('admin.operations.purchase-order-receiving')
    @elseif ($kind === 'receiving' && ($orderId = $record->details['purchase_order_id'] ?? null))
        <section class="inventory-panel">
            @if (auth()->user()->hasModulePermission('purchase-orders', 'view'))
                <a href="{{ route('admin.purchase-orders.show', $orderId) }}">View purchase order</a>
            @endif
            @if ($record->details['supplier_reference'] ?? null)
                <p>Supplier reference · {{ $record->details['supplier_reference'] }}</p>
            @endif
        </section>
    @endif

    @if ($kind === 'roles')
        <section class="inventory-panel">
            <h2>Module permissions</h2>
            @include('admin.roles.matrix', [
                'lockedPermissions' => true,
                'permissions' => \App\Auth\RolePermissions::customMatrix($record->details),
            ])
        </section>
    @endif

    @php
        $mayEditActions = auth()->user()->hasModulePermission(substr($routeBase, 6), 'edit');
    @endphp
    @if ($transitions || $mayEditActions && (($isInvoice && $record->status === 'unpaid') || ($kind === 'subscriptions' && $record->status === 'active')))
        <section class="inventory-panel">
            <h2>Actions</h2>
            @if ($transitions)
                <form class="inventory-inline" action="{{ route("$routeBase.status", $record) }}" method="post">
                    @csrf
                    @method('PATCH')
                    <label>New status
                        <select name="status" required>
                            <option value="">Select status</option>
                            @foreach ($transitions as $status)
                                <option value="{{ $status }}" @selected(old('status') === $status)>{{ $kind === 'permission-requests' && $status === 'approved' ? 'Approve and grant admin access' : Illuminate\Support\Str::headline($status) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Reason <input name="reason" maxlength="1000" value="{{ is_string(old('reason')) ? old('reason') : '' }}"></label>
                    <button>Update status</button>
                </form>
                @if (in_array('voided', $transitions, true)) <p class="pos-muted">Enter a reason to void this record.</p> @endif
                @if ($kind === 'permission-requests') <p class="pos-muted">Enter a reason for the decision. Approval grants access to all admin modules.</p> @endif
            @endif
            @if ($mayEditActions && $isInvoice && $record->status === 'unpaid'
                && (! ($matchReview['required'] ?? false) || $matchReview['decision'] === 'approved'))
                <form class="inventory-inline pos-secondary-form" action="{{ route("$routeBase.pay", $record) }}" method="post">
                    @csrf
                    <input type="hidden" name="payment_token" value="{{ is_string(old('payment_token')) ? old('payment_token') : $paymentToken }}">
                    <label>Payment amount (IDR)
                        <input type="number" name="amount" min="1" max="{{ $record->balance }}" required value="{{ is_scalar(old('amount')) ? old('amount') : '' }}">
                    </label>
                    <label>Payment reference <input name="reference" maxlength="150" value="{{ is_string(old('reference')) ? old('reference') : '' }}"></label>
                    <button>Record payment</button>
                </form>
            @endif
            @if ($mayEditActions && $kind === 'subscriptions' && $record->status === 'active')
                <form class="inventory-inline pos-secondary-form" action="{{ route("$routeBase.renew", $record) }}" method="post">
                    @csrf
                    <input type="hidden" name="renewal_date" value="{{ $record->occurred_on }}">
                    <button>Record renewal</button>
                </form>
            @endif
        </section>
    @endif

    @if ($record->postings->isNotEmpty())
        <section class="inventory-panel">
            <h2>Activity</h2>
            <div class="inventory-table-wrap">
                <table class="inventory-table">
                    <thead><tr><th scope="col">Action</th><th scope="col">Change</th><th scope="col">Note</th><th scope="col">Recorded at</th></tr></thead>
                    <tbody>
                        @foreach ($record->postings->sortByDesc('id') as $posting)
                            <tr><th scope="row">{{ Illuminate\Support\Str::headline($posting->action) }}</th>
                                <td>{{ $posting->value ? number_format($posting->value, 0, ',', '.') : '—' }}</td>
                                <td>{{ $posting->note ?? '—' }}</td>
                                <td>{{ $posting->created_at->timezone(config('inventory.timezone'))->format('Y-m-d H:i') }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
    </div>
    @endfragment
@endsection
