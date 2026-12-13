@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'approval_status'])
    <section class="inventory-panel">
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr><th scope="col">Request</th><th scope="col">Cashier and outlet</th><th scope="col">Amount</th><th scope="col">Reason</th><th scope="col">Decision</th></tr></thead>
                <tbody>
                    @forelse ($requests as $entry)
                        <tr>
                            <th scope="row">#{{ $entry->id }} · {{ $entry->title }}<br><small>{{ $entry->occurred_on }}</small></th>
                            <td>{{ $entry->user?->name ?? '—' }}<br>{{ $entry->location?->title ?? '—' }}</td>
                            <td>
                                Rp {{ number_format($entry->amount, 0, ',', '.') }}
                                @if ($entry->details['lines'] ?? [])
                                    <details>
                                        <summary>Items</summary>
                                        <ul>
                                            @foreach ($entry->details['lines'] as $line)
                                                <li>{{ $line['quantity'] }} × {{ $line['name'] }} · Rp {{ number_format($line['unit_price'], 0, ',', '.') }} each</li>
                                            @endforeach
                                        </ul>
                                    </details>
                                @endif
                            </td>
                            <td>
                                {{ $entry->details['reason'] }}
                                @if ($entry->related && auth()->user()->hasModulePermission('sales', 'view'))
                                    <br><a href="{{ route('admin.sales.show', $entry->related) }}">{{ $entry->related->receiptNumber() }}</a>
                                @endif
                            </td>
                            <td>
                                {{ ucfirst($entry->status) }}
                                @if ($entry->details['reviewed_at'] ?? null)
                                    <br>{{ $reviewers[$entry->details['reviewer_id']] ?? '—' }} · {{ $entry->details['reviewed_at'] }}
                                    <br>{{ $entry->details['review_note'] }}
                                @endif
                                @if ($entry->status === 'pending' && $entry->user_id !== auth()->id() && \App\Auth\RolePermissions::adminRoute(auth()->user(), 'admin.sales-approvals.decide'))
                                    <form action="{{ route('admin.sales-approvals.decide', $entry) }}" method="post">
                                        @csrf
                                        <label>Decision note <input name="note" maxlength="500" required></label>
                                        <div class="inventory-inline">
                                            <button name="decision" value="approved">Approve</button>
                                            <button name="decision" value="denied" class="inventory-secondary">Decline</button>
                                        </div>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No sales approvals yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $requests->links() }}
    </section>
@endsection
