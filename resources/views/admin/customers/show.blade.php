@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'customer_status'])
    <section class="inventory-panel inventory-form-panel">
        <div class="inventory-toolbar">
            <h2>{{ $customer->name }}</h2>
            <div class="inventory-inline">
                <a href="{{ route('admin.customers.customers', $customer->trashed() ? ['status' => 'archived'] : []) }}">Back to customers</a>
                @if ($customer->trashed() && auth()->user()->hasModulePermission('customers.customers', 'edit'))
                    <form action="{{ route('admin.customers.customers.restore', $customer) }}" method="post">
                        @csrf
                        @method('PATCH')
                        <button type="submit">Restore customer</button>
                    </form>
                @elseif (! $customer->trashed() && auth()->user()->hasModulePermission('customers.customers', 'edit'))
                    <a class="inventory-button" href="{{ route('admin.customers.customers.edit', $customer) }}">Edit customer</a>
                @endif
            </div>
        </div>

        <dl class="inventory-fields customer-details">
            <div><dt>Status</dt><dd>{{ $customer->trashed() ? 'Archived' : 'Active' }}</dd></div>
            <div><dt>Price tier</dt><dd>{{ $priceTier ? $priceTier->name.($priceTier->details['enabled'] ? '' : ' (disabled)') : 'Standard pricing' }}</dd></div>
            <div><dt>Company</dt><dd>{{ $customer->company ?? '—' }}</dd></div>
            <div><dt>Email</dt><dd>{{ $customer->email ?? '—' }}</dd></div>
            <div><dt>Phone</dt><dd>{{ $customer->phone ?? '—' }}</dd></div>
            <div><dt>Address</dt><dd>{{ $customer->address ?? '—' }}</dd></div>
            @foreach (['address_line_2' => 'Address line 2', 'city' => 'City', 'province' => 'State / province', 'postal_code' => 'Postal code', 'country' => 'Country', 'account_number' => 'Account number', 'terms' => 'Payment terms', 'comments' => 'Comments', 'sale_message' => 'Register message'] as $field => $label)
                @if (filled($customer->profile[$field] ?? null))
                    <div><dt>{{ $label }}</dt><dd>{{ $field === 'terms' ? Illuminate\Support\Str::headline($customer->profile[$field]) : $customer->profile[$field] }}</dd></div>
                @endif
            @endforeach
            @if (!empty($customer->profile['additional_phones']))
                <div><dt>Additional phone numbers</dt><dd>{{ implode(', ', $customer->profile['additional_phones']) }}</dd></div>
            @endif
            @if (!empty($customer->profile['image']) || !empty($customer->profile['files']))
                <div><dt>Image and attachments</dt><dd>@include('admin.customers.files')</dd></div>
            @endif
            <div><dt>Internal notes</dt><dd>{{ $customer->notes ?? '—' }}</dd></div>
        </dl>

        @unless ($customer->trashed() || ! auth()->user()->hasModulePermission('customers.customers', 'delete'))
            <details class="inventory-delete">
                <summary>Archive customer</summary>
                <form action="{{ route('admin.customers.customers.archive', $customer) }}" method="post">
                    @csrf
                    @method('DELETE')
                    <p>Move {{ $customer->name }} to the archived customers list?</p>
                    <button type="submit" class="inventory-danger">Confirm archive</button>
                </form>
            </details>
        @endunless
    </section>
    <section class="inventory-panel inventory-form-panel" id="customer-account">
        <h2>Loyalty and store credit</h2>
        <dl class="inventory-fields customer-details">
            <div><dt>Loyalty points</dt><dd>{{ number_format($customer->loyalty_points) }}</dd></div>
            <div><dt>Store credit balance</dt><dd>Rp {{ number_format($customer->store_credit, 0, ',', '.') }}</dd></div>
        </dl>
        @if ($customer->loyalty_points < 0)
            <p>Returns reversed points already redeemed. New earnings offset this balance before points can be redeemed again.</p>
        @endif
        <p class="pos-muted">Earn 1 point per Rp 1.000 paid at checkout. Each point is worth Rp 10. Amounts covered by points, store credit, or an unpaid invoice earn no points.</p>
        @if (! $customer->trashed() && auth()->user()->hasModulePermission('customers.customers', 'adjust-credit'))
            <details>
                <summary>Adjust store credit</summary>
                <form method="post" action="{{ route('admin.customers.customers.credit', $customer) }}" class="inventory-fields">
                    @csrf
                    <input type="hidden" name="token" value="{{ old('token', (string) Str::uuid()) }}">
                    <label>Adjustment
                        <select name="direction">
                            <option value="add" @selected(old('direction') === 'add')>Add credit</option>
                            <option value="remove" @selected(old('direction') === 'remove')>Remove credit</option>
                        </select>
                    </label>
                    <label>Amount (IDR) <input name="amount" type="number" min="1" max="999999999" step="1" value="{{ old('amount') }}" required></label>
                    <label>Reason <input name="reason" maxlength="500" value="{{ old('reason') }}" required></label>
                    <div><button type="submit">Save adjustment</button></div>
                </form>
            </details>
        @endif

        <h3>Account history</h3>
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr><th scope="col">Recorded at</th><th scope="col">Transaction</th><th scope="col">Points</th><th scope="col">Store credit (IDR)</th><th scope="col">Reference</th><th scope="col">Recorded by</th><th scope="col">Reason</th></tr></thead>
                <tbody>
                    @forelse ($history as $entry)
                        <tr>
                            <td>{{ $entry->created_at }}</td><td>{{ Str::headline($entry->action) }}</td>
                            <td>{{ $entry->points ? sprintf('%+d', $entry->points) : '—' }}</td>
                            <td>{{ $entry->credit ? ($entry->credit > 0 ? '+' : '−').number_format(abs($entry->credit), 0, ',', '.') : '—' }}</td>
                            <td>{{ $entry->reference ?? ($entry->kind === 'sales' ? 'S-'.$entry->pos_record_id : '—') }}</td>
                            <td>{{ $entry->actor ?? '—' }}</td><td>{{ $entry->note ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7">No loyalty or store credit transactions yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $history->links() }}
    </section>
@endsection
