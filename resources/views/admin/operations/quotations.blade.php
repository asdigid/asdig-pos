@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'quotation_status'])
    <section class="inventory-panel">
        <form action="{{ route('admin.sales-quotations') }}" method="get" class="inventory-inline">
            <label>Search <input name="q" type="search" value="{{ $search }}" maxlength="120" placeholder="Reference or customer"></label>
            <label>Status
                <select name="status">
                    <option value="">All statuses</option>
                    @foreach (['issued', 'converted', 'expired'] as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit">Apply</button>
            <a href="{{ route('admin.sales-quotations') }}">Reset</a>
        </form>
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr><th scope="col">Quotation</th><th scope="col">Customer</th><th scope="col">Outlet</th><th scope="col">Issued</th><th scope="col">Expiry</th><th scope="col">Status</th><th scope="col">Total</th><th scope="col">Sale</th></tr></thead>
                <tbody>
                    @forelse ($quotes as $quote)
                        <tr>
                            <th scope="row"><a href="{{ route('admin.sales-quotations.show', $quote) }}">{{ $quote->reference }}</a></th>
                            <td>{{ $quote->customer?->name ?? 'Walk-in' }}</td>
                            <td>{{ $quote->location?->title ?? '—' }}</td>
                            <td>{{ $quote->occurred_on }}</td>
                            <td>
                                {{ $quote->details['expires_on'] ?? 'No expiry' }}
                                @if ($quote->status === 'issued' && auth()->user()->hasModulePermission('sales', 'add'))
                                    <details>
                                        <summary>Change expiry</summary>
                                        <form action="{{ route('admin.sales-quotations.expiry', $quote) }}" method="post">
                                            @csrf
                                            @method('PUT')
                                            <label>Valid through <input type="date" name="expires_on" min="{{ $quote->occurred_on }}" value="{{ $quote->details['expires_on'] ?? '' }}" required></label>
                                            <button type="submit">Save</button>
                                        </form>
                                    </details>
                                @endif
                            </td>
                            <td>{{ $quote->quotationExpired() ? 'Expired' : ucfirst($quote->status) }}</td>
                            <td>Rp {{ number_format($quote->amount, 0, ',', '.') }}</td>
                            <td>
                                @if ($sale = $sales->get($quote->id))
                                    <a href="{{ route('admin.sales.show', $sale) }}">{{ $sale->receiptNumber() }}</a>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8">No matching quotations.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $quotes->links() }}
    </section>
@endsection
