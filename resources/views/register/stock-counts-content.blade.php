@php($routeBase = ($adminStock ?? false) ? 'admin.' : 'register.')
@if (session('stock_count_status'))
    <p role="status">{{ session('stock_count_status') }}</p>
@endif
@if ($errors->any())
    <ul role="alert">
        @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif

<section class="register-card">
    <form method="get" action="{{ route($routeBase.'stock-counts') }}" class="register-inline">
        <label>Location
            <select name="location">
                <option value="">Unassigned stock</option>
                @foreach ($locations as $outlet)
                    <option value="{{ $outlet->id }}" @selected($location === $outlet->id)>{{ $outlet->title }}</option>
                @endforeach
            </select>
        </label>
        <label>Search items <input type="search" name="q" value="{{ $search }}" maxlength="150" placeholder="Item name or SKU"></label>
        <button type="submit" class="register-secondary">Apply</button>
    </form>
    @if ($location === null)
        <p>Unassigned stock includes quantities recorded before outlet tracking. Set opening counts for each outlet and reconcile the remaining unassigned stock separately.</p>
    @endif
</section>

@if ($selected)
    @php($onHand = \App\Operations\StockLedger::onHand($selected, $location))
    <section class="register-card">
        <h2>Count {{ $selected->name }}</h2>
        <p>Recorded on hand <strong>{{ $onHand }}</strong></p>
        @if (auth()->user()->hasModulePermission('stock-counts', 'add'))
        <form method="post" action="{{ route($routeBase.'stock-counts.store') }}">
            @csrf
            <input type="hidden" name="location" value="{{ $location }}">
            <input type="hidden" name="item" value="{{ $selected->id }}">
            <input type="hidden" name="expected" value="{{ $onHand }}">
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="q" value="{{ $search }}">
            <label>Counted quantity <input name="counted" type="number" inputmode="numeric" min="0" max="999999999" step="1" required></label>
            <label>Reason <textarea name="reason" rows="2" maxlength="1000" required>{{ old('reason') }}</textarea></label>
            <button type="submit">Save stock count</button>
        </form>
        @endif
        @if ($history->isNotEmpty())
            <h3>Recent counts</h3>
            <div class="register-held-table-wrap">
                <table class="register-held-table">
                    <thead><tr><th>Date</th><th>Counted by</th><th>Previous</th><th>Counted</th><th>Reason</th></tr></thead>
                    <tbody>
                        @foreach ($history as $count)
                            <tr>
                                <td>{{ $count->created_at->timezone(config('inventory.timezone'))->format('Y-m-d H:i') }}</td>
                                <td>{{ $count->user?->name ?? 'Former employee' }}</td>
                                <td>{{ $count->details['before'] }}</td>
                                <td>{{ $count->details['counted'] }}</td>
                                <td>{{ $count->details['reason'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endif

<section class="register-card">
    <div class="register-held-table-wrap">
        <table class="register-held-table">
            <thead><tr><th>Item</th><th>SKU</th><th>On hand</th><th>Action</th></tr></thead>
            <tbody>
                @forelse ($records as $record)
                    <tr>
                        <th scope="row">{{ $record->name }}</th>
                        <td>{{ $record->code }}</td>
                        <td>{{ \App\Operations\StockLedger::onHand($record, $location) }} {{ $record->details['unit'] ?? '' }}</td>
                        <td><a href="{{ route($routeBase.'stock-counts', ['location' => $location, 'q' => $search, 'item' => $record->id, 'page' => $records->currentPage()]) }}">{{ auth()->user()->hasModulePermission('stock-counts', 'add') ? 'Count' : 'History' }} <span class="sr-only">{{ $record->name }}</span></a></td>
                    </tr>
                @empty
                    <tr><td colspan="4">No matching items.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <nav class="register-inline" aria-label="Item pages">
        @if ($records->previousPageUrl()) <a href="{{ $records->previousPageUrl() }}">Previous</a> @endif
        @if ($records->nextPageUrl()) <a href="{{ $records->nextPageUrl() }}">Next</a> @endif
    </nav>
</section>
