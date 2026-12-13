@php($routeBase = ($adminStock ?? false) ? 'admin.' : 'register.')
@if (session('stock_transfer_status'))
    <p role="status">{{ session('stock_transfer_status') }}</p>
@endif
@if ($errors->any())
    <ul role="alert">
        @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif

@if (auth()->user()->hasModulePermission('stock-transfers', 'add'))
<section class="register-card">
    <h2>Dispatch stock</h2>
    @if ($locations->count() < 2)
        <p>Stock transfers require two active outlets.</p>
    @else
        <form method="get" action="{{ route($routeBase.'stock-transfers') }}" class="register-inline">
            <label>Find item <input type="search" name="q" value="{{ $search }}" maxlength="150" placeholder="Item name or SKU"></label>
            <button type="submit" class="register-secondary">Search</button>
        </form>

        @if ($selected)
            <h3>{{ $selected->name }}</h3>
            <form method="post" action="{{ route($routeBase.($adminStock ? 'stock-transfers.store' : 'stock-transfers.dispatch')) }}">
                @csrf
                <input type="hidden" name="item" value="{{ $selected->id }}">
                <input type="hidden" name="token" value="{{ old('token', (string) \Illuminate\Support\Str::uuid()) }}">
                <div class="register-inline">
                    <label>Source outlet
                        <select name="source" required>
                            <option value="">Select an outlet</option>
                            @foreach ($locations as $outlet)
                                <option value="{{ $outlet->id }}" @selected((string) old('source') === (string) $outlet->id)>{{ $outlet->title }} · {{ \App\Operations\StockLedger::onHand($selected, $outlet->id) }} on hand</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Destination outlet
                        <select name="destination" required>
                            <option value="">Select an outlet</option>
                            @foreach ($locations as $outlet)
                                <option value="{{ $outlet->id }}" @selected((string) old('destination') === (string) $outlet->id)>{{ $outlet->title }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Quantity <input type="number" name="quantity" min="1" max="999999999" step="1" value="{{ old('quantity') }}" required></label>
                </div>
                <label>Notes <textarea name="notes" rows="2" maxlength="1000">{{ old('notes') }}</textarea></label>
                <button type="submit">Dispatch transfer</button>
            </form>
        @endif

        <div class="register-held-table-wrap">
            <table class="register-held-table">
                <thead><tr><th scope="col">Item</th><th scope="col">SKU</th><th scope="col">Action</th></tr></thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <th scope="row">{{ $item->name }}</th>
                            <td>{{ $item->code }}</td>
                            <td><a href="{{ route($routeBase.'stock-transfers', ['item' => $item->id, 'q' => $search, 'items_page' => $items->currentPage()]) }}" aria-label="Select {{ $item->name }}">Select</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="3">No matching items.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <nav class="register-inline" aria-label="Item pages">
            @if ($items->previousPageUrl()) <a href="{{ $items->previousPageUrl() }}">Previous</a> @endif
            @if ($items->nextPageUrl()) <a href="{{ $items->nextPageUrl() }}">Next</a> @endif
        </nav>
    @endif
</section>
@endif

<section class="register-card">
    <h2>Transfer history</h2>
    <div class="register-held-table-wrap">
        <table class="register-held-table">
            <thead><tr><th scope="col">Transfer</th><th scope="col">Outlets</th><th scope="col">Quantity</th><th scope="col">Dispatched</th><th scope="col">Status</th></tr></thead>
            <tbody>
                @forelse ($transfers as $transfer)
                    <tr>
                        <th scope="row">
                            {{ $transfer->title }}<br>
                            <small>{{ $transfer->details['sku'] }} · {{ $transfer->reference }}</small>
                            @if ($transfer->details['notes']) <p>{{ $transfer->details['notes'] }}</p> @endif
                        </th>
                        <td>{{ $transfer->details['source'] }} → {{ $transfer->details['destination'] }}</td>
                        <td>{{ $transfer->lines->first()->quantity }}</td>
                        <td>{{ $transfer->created_at->timezone(config('inventory.timezone'))->format('Y-m-d H:i') }}<br>{{ $transfer->user?->name }}</td>
                        <td>
                            @if ($transfer->status === 'in-transit')
                                <p>In transit</p>
                                @if (auth()->user()->hasModulePermission('stock-transfers', 'edit'))
                                <form method="post" action="{{ route($routeBase.'stock-transfers.receive', $transfer) }}">
                                    @csrf
                                    <button type="submit" aria-label="Receive transfer {{ $transfer->reference }}">Receive transfer</button>
                                </form>
                                @endif
                            @else
                                Received {{ $transfer->details['received_at'] }}<br>{{ $transfer->details['receiver_name'] }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">No transfers yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <nav class="register-inline" aria-label="Transfer pages">
        @if ($transfers->previousPageUrl()) <a href="{{ $transfers->previousPageUrl() }}">Previous</a> @endif
        @if ($transfers->nextPageUrl()) <a href="{{ $transfers->nextPageUrl() }}">Next</a> @endif
    </nav>
</section>
