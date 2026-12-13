@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'operation_status'])
    <section class="inventory-panel">
        <form method="get" action="{{ route("admin.$workflow") }}" class="inventory-inline">
            <label>From <input type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
            <label>To <input type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
            @if ($locations->isNotEmpty())
                <label>Location
                    <select name="location">
                        <option value="">All locations</option>
                        @foreach ($locations as $location)
                            <option value="{{ $location->id }}" @selected(($filters['location'] ?? null) == $location->id)>{{ $location->title }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            @if (count($statuses) > 1)
                <label>Status
                    <select name="status">
                        <option value="">All statuses</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected(($filters['status'] ?? null) === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <label>Search <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Reference, customer, or cashier" maxlength="120"></label>
            <button type="submit">Apply</button>
            <a href="{{ route("admin.$workflow") }}">Reset</a>
        </form>
        @php($shift = $workflow === 'register-shifts')
        @php($return = $workflow === 'register-returns')
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead>
                    <tr>
                        @if ($activity)
                            <th scope="col">Recorded at (WIB)</th><th scope="col">Record</th><th scope="col">Location</th>
                            <th scope="col">Action</th><th scope="col">Change</th><th scope="col">Note</th>
                        @else
                            <th scope="col">Date</th><th scope="col">{{ $shift ? 'Shift' : 'Record' }}</th><th scope="col">Cashier</th><th scope="col">Status</th>
                            @if ($shift)
                                <th scope="col">Opening cash</th><th scope="col">Expected</th><th scope="col">Counted</th><th scope="col">Difference</th>
                            @else
                                <th scope="col">Location</th><th scope="col">{{ $return ? 'Original sale' : 'Table' }}</th>
                                @if ($return)<th scope="col">Return value</th>@endif
                            @endif
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        @if ($activity)
                            <tr>
                                <td>{{ $row->recorded_at }}</td>
                                <td>
                                    @if ($row->kind === 'sales' && auth()->user()->hasModulePermission('sales', 'view'))
                                        <a href="{{ route('admin.sales.show', $row->pos_record_id) }}">{{ $row->reference ?? 'S-'.$row->pos_record_id }}</a>
                                    @else
                                        {{ $row->reference ?? '#'.$row->pos_record_id }}
                                    @endif
                                    <small>{{ Str::headline($row->kind) }}</small>
                                </td>
                                <td>{{ $row->outlet ?? '—' }}</td><td>{{ Str::headline($row->action) }}</td>
                                <td>{{ $row->value ?? '—' }}</td><td>{{ $row->note ?? '—' }}</td>
                            </tr>
                        @else
                            <tr>
                                <td>{{ $row->occurred_on }}</td>
                                <td>
                                    @if (in_array($workflow, ['register-returns', 'register'], true))
                                        <a href="{{ route("admin.$workflow.show", $row) }}">{{ $row->title }}</a>
                                    @else
                                        {{ $row->title }}
                                    @endif
                                    @if ($row->reference)<small>{{ $row->reference }}</small>@endif
                                </td>
                                <td>{{ $row->user?->name ?? '—' }}</td><td>{{ ucfirst($row->status) }}</td>
                                @if ($shift)
                                    <td>{{ number_format($row->amount, 0, ',', '.') }}</td>
                                    @foreach (['expected', 'counted', 'difference'] as $field)
                                        <td>{{ isset($row->details[$field]) ? number_format($row->details[$field], 0, ',', '.') : '—' }}</td>
                                    @endforeach
                                @else
                                    <td>{{ $row->location?->title ?? '—' }}</td>
                                    <td>
                                        @if ($return && $row->related?->kind === 'sales')
                                            <a href="{{ route('admin.sales.show', $row->related) }}">{{ $row->related->receiptNumber() }}</a>
                                        @else
                                            {{ $return ? '—' : ($row->details['table'] ?? '—') }}
                                        @endif
                                    </td>
                                    @if ($return)<td>Rp {{ number_format($row->amount, 0, ',', '.') }}</td>@endif
                                @endif
                            </tr>
                        @endif
                    @empty
                        <tr><td colspan="{{ $shift ? 8 : ($return ? 7 : 6) }}">No matching records.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $rows->links() }}
    </section>
@endsection
