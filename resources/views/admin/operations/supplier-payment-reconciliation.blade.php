@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'reconciliation_status'])
    @php
        $canReconcile = auth()->user()->hasModulePermission('invoices.suppliers', 'record-payment');
        $money = fn ($amount) => 'Rp '.number_format($amount, 0, ',', '.');
        $statuses = ['unmatched' => 'Unmatched', 'matched' => 'Matched, not cleared', 'difference' => 'Amount difference', 'cleared' => 'Cleared'];
        $summaryLabels = ['cleared' => 'Cleared payments', 'matched' => 'Waiting to clear', 'unmatched' => 'Unmatched bank debits', 'difference' => 'Amount differences'];
        $bankDates = array_filter(compact('from', 'to'));
        $reconciliationUrl = fn ($params = []) => route('admin.invoices.suppliers.reconciliation', [...$bankDates, ...$params]);
    @endphp

    <section class="inventory-panel">
        <h2>Bank Reconciliation Summary</h2>
        <p>Totals use the bank statement date and each entry’s current status.</p>
        <form action="{{ route('admin.invoices.suppliers.reconciliation') }}" method="get" class="inventory-inline">
            <label>Statement date from <input type="date" name="from" value="{{ $from }}"></label>
            <label>Statement date to <input type="date" name="to" value="{{ $to }}"></label>
            <button type="submit">Apply dates</button>
            <a href="{{ route('admin.invoices.suppliers.reconciliation') }}">Reset dates</a>
        </form>
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr><th scope="col">Bank entry status</th><th scope="col">Entries</th><th scope="col">Total bank debits (IDR)</th></tr></thead>
                <tbody>
                    @foreach ($summaryLabels as $key => $label)
                        <tr>
                            <th scope="row"><a href="{{ $reconciliationUrl(['bank_status' => $key]) }}#bank-entries">{{ $label }}</a></th>
                            <td>{{ $summary->get($key)?->entry_count ?? 0 }}</td>
                            <td>{{ $money($summary->get($key)?->total ?? 0) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    @if ($selected)
        <section class="inventory-panel">
            <h2>Selected payment batch</h2>
            <p><a href="{{ route('admin.invoices.suppliers.batch-show', $selected) }}">{{ $selected->details['payment_reference'] }}</a>
                · {{ $selected->related?->title ?? '—' }} · {{ $money($selected->amount) }}</p>
            <p><strong>{{ $statuses[$selectedEntry?->status ?? 'unmatched'] }}</strong></p>
            @if ($selectedEntry)
                <p>Bank entry · {{ $selectedEntry->details['bank_reference'] }} · {{ $selectedEntry->occurred_on }} · {{ $money($selectedEntry->amount) }}</p>
                @if ($selectedEntry->status === 'difference')
                    <p>Bank amount minus batch amount · {{ $money($selectedEntry->amount - $selected->amount) }}</p>
                @elseif ($selectedEntry->status === 'cleared')
                    <p>Cleared {{ $selectedEntry->details['cleared_at'] }} (WIB)</p>
                @endif
            @endif
            @if ($canReconcile && ($selectedEntry?->status !== 'cleared'))
                @if ($selectedEntry)
                    <form action="{{ route('admin.invoices.suppliers.reconcile', $selected) }}" method="post" class="inventory-inline">
                        @csrf
                        @if ($selectedEntry->status === 'matched')
                            <button name="action" value="clear">Mark as cleared</button>
                        @endif
                        <button name="action" value="unmatch" class="inventory-secondary">Unlink bank entry</button>
                    </form>
                @elseif ($matchEntries->isNotEmpty())
                    <form action="{{ route('admin.invoices.suppliers.reconcile', $selected) }}" method="post" class="inventory-inline">
                        @csrf
                        <label>Unmatched bank entry
                            <select name="entry" required>
                                <option value="">Select a bank entry</option>
                                @foreach ($matchEntries as $entry)
                                    <option value="{{ $entry->id }}">{{ $entry->occurred_on }} · {{ $entry->details['bank_reference'] }} · {{ $money($entry->amount) }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button name="action" value="match">Match bank entry</button>
                    </form>
                    <p>Use the bank reference search or pagination below to find other unmatched entries.</p>
                @else
                    <p><a href="{{ route('admin.invoices.suppliers.reconciliation', ['batch' => $selected->id]) }}#bank-entries">Browse all unmatched bank entries</a></p>
                @endif
            @endif
        </section>
    @endif

    <section class="inventory-panel">
        <h2>Payment batches</h2>
        <form action="{{ route('admin.invoices.suppliers.reconciliation') }}" method="get" class="inventory-inline">
            @foreach ($bankDates as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            @if ($bankStatus)<input type="hidden" name="bank_status" value="{{ $bankStatus }}">@endif
            <label>Status
                <select name="status">
                    <option value="">All batches</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit">Apply</button>
        </form>
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr><th scope="col">Payment reference</th><th scope="col">Supplier</th><th scope="col">Recorded on</th><th scope="col">Batch amount</th><th scope="col">Bank amount</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @forelse ($batches as $batch)
                        <tr>
                            <th scope="row"><a href="{{ $reconciliationUrl(['batch' => $batch->id, 'status' => $status, 'bank_q' => $bankSearch ?: null, 'bank_status' => $bankStatus]) }}">{{ $batch->details['payment_reference'] }}</a></th>
                            <td>{{ $batch->related?->title ?? '—' }}</td>
                            <td>{{ $batch->occurred_on }}</td>
                            <td>{{ $money($batch->amount) }}</td>
                            <td>{{ $batch->bankPaymentEntry ? $money($batch->bankPaymentEntry->amount) : '—' }}</td>
                            <td>{{ $statuses[$batch->bankPaymentEntry?->status ?? 'unmatched'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">No payment batches match this filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $batches->links() }}
    </section>

    <section class="inventory-panel" id="bank-entries">
        <h2>{{ $bankStatus ? $summaryLabels[$bankStatus] : 'Unmatched bank entries' }}</h2>
        @if ($bankStatus)
            <p><a href="{{ $reconciliationUrl(['batch' => $selected?->id]) }}#bank-entries">Show all unresolved bank entries</a></p>
        @endif
        @if ($canReconcile)
            <details @if ($errors->has('statement')) open @endif>
                <summary>Import bank statement CSV</summary>
                <p>Use the batch payment reference, a bank date in YYYY-MM-DD format, and a positive whole-rupiah debit amount. Repeated entries with the same reference, date, and amount are skipped.</p>
                <p><a href="#statement-import-history">View statement import history</a></p>
                <form action="{{ route('admin.invoices.suppliers.bank-import') }}" method="post" enctype="multipart/form-data" class="inventory-inline">
                    @csrf
                    <label>Bank statement CSV <input type="file" name="statement" accept=".csv,text/csv" required></label>
                    <button type="submit">Import and match</button>
                    <a href="{{ route('admin.invoices.suppliers.bank-template') }}">Download CSV template</a>
                </form>
            </details>
            <details @if ($errors->has('bank_reference') || $errors->has('bank_date') || $errors->has('amount')) open @endif>
                <summary>Add bank statement debit</summary>
                <form action="{{ route('admin.invoices.suppliers.bank-entry') }}" method="post" class="inventory-inline">
                    @csrf
                    <input type="hidden" name="token" value="{{ old('token', (string) Str::uuid()) }}">
                    <label>Bank reference <input name="bank_reference" maxlength="150" value="{{ old('bank_reference') }}" required></label>
                    <label>Bank date <input type="date" name="bank_date" value="{{ old('bank_date', now(config('inventory.timezone'))->toDateString()) }}" required></label>
                    <label>Debit amount (IDR) <input type="number" name="amount" min="1" step="1" value="{{ old('amount') }}" required></label>
                    <button type="submit">Save bank entry</button>
                </form>
            </details>
        @endif
        <form action="{{ route('admin.invoices.suppliers.reconciliation') }}" method="get" class="inventory-inline">
            @foreach ($bankDates as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            @if ($bankStatus)<input type="hidden" name="bank_status" value="{{ $bankStatus }}">@endif
            @if ($selected)<input type="hidden" name="batch" value="{{ $selected->id }}">@endif
            @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
            <label>Search bank reference <input type="search" name="bank_q" value="{{ $bankSearch }}" maxlength="150"></label>
            <button type="submit">Search</button>
        </form>
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr><th scope="col">Bank reference</th><th scope="col">Bank date</th><th scope="col">Debit amount</th><th scope="col">Batch</th><th scope="col">Review reason</th></tr></thead>
                <tbody>
                    @forelse ($entries as $entry)
                        <tr>
                            <th scope="row">{{ $entry->details['bank_reference'] }}</th>
                            <td>{{ $entry->occurred_on }}</td>
                            <td>{{ $money($entry->amount) }}</td>
                            <td>
                                @if ($entry->related)
                                    <a href="{{ $reconciliationUrl(['batch' => $entry->related_id, 'bank_status' => $bankStatus]) }}">{{ $entry->related->details['payment_reference'] }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $entry->status === 'difference' && $entry->related ? 'Bank minus batch: '.$money($entry->amount - $entry->related->amount) : ($entry->details['review_reason'] ?? '—') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No bank entries match this view.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $entries->links() }}
    </section>

    <section class="inventory-panel" id="statement-import-history">
        <h2>Statement Import History</h2>
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr><th scope="col">CSV file</th><th scope="col">Uploaded by</th><th scope="col">Uploaded at (WIB)</th><th scope="col">Imported</th><th scope="col">Matched on import</th><th scope="col">Needed review</th><th scope="col">Duplicates skipped</th></tr></thead>
                <tbody>
                    @forelse ($imports as $import)
                        <tr>
                            <th scope="row">{{ $import->title }}</th>
                            <td>{{ $import->user?->name ?? '—' }}</td>
                            <td>{{ $import->created_at->timezone(config('inventory.timezone'))->format('Y-m-d H:i') }}</td>
                            <td>{{ $import->details['imported'] }}</td>
                            <td>{{ $import->details['matched'] }}</td>
                            <td>{{ $import->details['needs_review'] }}</td>
                            <td>{{ $import->details['duplicates'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7">No statement imports recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $imports->fragment('statement-import-history')->links() }}
    </section>
@endsection
