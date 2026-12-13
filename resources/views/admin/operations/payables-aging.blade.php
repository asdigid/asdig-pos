@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'operation_status'])
    @php
        $money = fn ($amount) => 'Rp '.number_format($amount, 0, ',', '.');
        $canBatch = auth()->user()->hasModulePermission('invoices.suppliers', 'record-payment');
        $hasEligible = $canBatch && $rows->contains(fn ($row) => ! $row['blocked'] && $row['invoice']->related_id);
        $columns = ['outstanding' => 'Outstanding', 'soon' => 'Due within 7 days', 'overdue' => 'Overdue', 'blocked' => 'Needs approval'];
    @endphp
    <section class="inventory-panel">
        <p><a href="{{ route('admin.invoices.suppliers.reconciliation') }}">Supplier Payment Reconciliation</a></p>
        <form method="get" action="{{ route('admin.invoices.suppliers.aging') }}" class="inventory-inline">
            <label>Supplier
                <select name="supplier">
                    <option value="">All suppliers</option>
                    @foreach ($suppliers as $id => $name)
                        <option value="{{ $id }}" @selected((string) $supplier === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Show invoices
                <select name="focus">
                    <option value="">All outstanding invoices</option>
                    @foreach (['due-soon' => 'Due within 7 days', 'overdue' => 'Overdue', 'approval' => 'Needs approval'] as $value => $label)
                        <option value="{{ $value }}" @selected($focus === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit">Apply</button>
            <a href="{{ route('admin.invoices.suppliers.aging') }}">Reset</a>
        </form>
        <p>Balances as of {{ $asOf }} (WIB). Due within 7 days includes today. Needs approval includes declined invoices that still require approval and can overlap either due-date group.</p>
    </section>

    <section class="inventory-panel">
        <h2>Outstanding by supplier</h2>
        <p>The supplier filter applies to both tables. The invoice filter applies to the invoice list.</p>
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr><th scope="col">Supplier</th>@foreach ($columns as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse ($summary as $id => $row)
                        <tr>
                            <th scope="row">
                                @if ($id)
                                    <a href="{{ route('admin.invoices.suppliers.aging', ['supplier' => $id, 'focus' => $focus]) }}">{{ $row['supplier'] }}</a>
                                @else
                                    {{ $row['supplier'] }}
                                @endif
                            </th>
                            @foreach ($columns as $key => $label)<td>{{ $money($row[$key]) }}</td>@endforeach
                        </tr>
                    @empty
                        <tr><td colspan="5">No outstanding supplier balances.</td></tr>
                    @endforelse
                </tbody>
                <tfoot><tr><th scope="row">Total</th>@foreach ($columns as $key => $label)<td>{{ $money($totals[$key]) }}</td>@endforeach</tr></tfoot>
            </table>
        </div>
    </section>

    <section class="inventory-panel">
        <div class="inventory-toolbar">
            <h2>Outstanding invoices</h2>
            @if (\App\Operations\SupplierInvoiceApproval::canReview(auth()->user()))
                <a href="{{ route('admin.supplier-invoice-approvals') }}">Supplier Invoice Approvals</a>
            @endif
        </div>
        @if ($canBatch)
            <p>Select invoices for one supplier from this page to record a payment for their full outstanding balances.</p>
            <form method="post" action="{{ route('admin.invoices.suppliers.batch-pay') }}">
                @csrf
                <input type="hidden" name="batch_token" value="{{ old('batch_token', (string) Str::uuid()) }}">
        @endif
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr>@if ($canBatch)<th scope="col">Select</th>@endif<th scope="col">Invoice</th><th scope="col">Supplier</th><th scope="col">Due date</th><th scope="col">Due status</th><th scope="col">Outstanding</th><th scope="col">Approval</th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            @if ($canBatch)
                                <td>
                                    @if (! $row['blocked'] && $row['invoice']->related_id)
                                        <input type="checkbox" name="invoices[]" value="{{ $row['invoice']->id }}"
                                            aria-label="Select {{ $row['invoice']->title }}" @checked(in_array($row['invoice']->id, (array) old('invoices', [])))>
                                        <input type="hidden" name="balances[{{ $row['invoice']->id }}]" value="{{ $row['invoice']->balance }}">
                                    @else
                                        —
                                    @endif
                                </td>
                            @endif
                            <th scope="row"><a href="{{ route('admin.invoices.suppliers.show', $row['invoice']) }}">{{ $row['invoice']->title }}</a></th>
                            <td>{{ $row['invoice']->related?->title ?? '—' }}</td>
                            <td>{{ $row['invoice']->occurred_on }}</td>
                            <td>{{ $row['dueLabel'] }}</td>
                            <td>{{ $money($row['invoice']->balance) }}</td>
                            <td>{{ $row['approval'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canBatch ? 7 : 6 }}">No outstanding invoices match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($canBatch)
                @if ($hasEligible)
                    <div class="inventory-inline">
                        <label>Payment reference <input name="reference" value="{{ old('reference') }}" maxlength="150" required></label>
                        <button type="submit">Record payment batch</button>
                    </div>
                @endif
            </form>
        @endif
        {{ $rows->links() }}
    </section>

    @if ($recentBatches->isNotEmpty())
        <section class="inventory-panel">
            <h2>Recent payment batches</h2>
            <ul>
                @foreach ($recentBatches as $batch)
                    <li>
                        <a href="{{ route('admin.invoices.suppliers.batch-show', $batch) }}">{{ $batch->details['payment_reference'] }}</a>
                        · {{ $batch->related?->title }} · {{ $batch->occurred_on }} · {{ $money($batch->amount) }}
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
