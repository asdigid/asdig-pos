@extends('admin.page')

@section('workspace')
    @php
        $stockActions = $kind === 'items' && auth()->user()->hasModulePermission('stock-counts', 'view');
        $mayAdjust = $stockActions && auth()->user()->hasModulePermission('stock-counts', 'add');
        $mayEdit = auth()->user()->hasModulePermission("inventory.$kind", 'edit');
    @endphp
    @if ($kind === 'categories' && $mayEdit)
        <script src="{{ asset('js/admin-category-drag.js') }}" defer></script>
    @endif
    @include('admin.feedback', ['statusKey' => 'inventory_status'])
    <section class="inventory-panel" data-admin-inventory="{{ $definition['singular'] }}">
        <div class="inventory-toolbar">
            <form class="inventory-inline sales-filters" action="{{ route("admin.inventory.$kind") }}">
                <input type="search" name="q" maxlength="150" value="{{ $search }}" aria-label="Search {{ strtolower($title) }}" placeholder="Search {{ strtolower($title) }}">
                @if ($kind === 'items')
                    <select name="category_scope" aria-label="Filter by category assignment">
                        <option value="">All category assignments</option>
                        <option value="parent" @selected($parentCategoriesOnly)>Parent categories only</option>
                    </select>
                @endif
                <button type="reset" class="inventory-secondary">Reset</button>
            </form>
            @if ($kind === 'items' && $mayEdit)
                <a href="{{ route('admin.inventory.items.bulk-update') }}">Bulk update items</a>
            @endif
            @if (auth()->user()->hasModulePermission("inventory.$kind", 'add'))
            <div class="inventory-inline">
                <a href="{{ route("admin.inventory.$kind.import") }}">Import Excel or CSV</a>
                <a class="inventory-button" href="{{ route("admin.inventory.$kind.create") }}">Add {{ $definition['singular'] }}</a>
            </div>
            @endif
        </div>

        <p class="inventory-feedback" data-feedback-tone="error" data-sales-error role="alert" hidden></p>
        <div class="sales-table-region">
            <div class="sales-table-loader" data-sales-loader role="status" hidden><span class="sales-spinner" aria-hidden="true"></span>Loading {{ strtolower($title) }}…</div>
            <div data-sales-table aria-busy="false">
                @fragment('inventory-table')
                @if ($browseCategories)
                    @include('admin.inventory.category-tree')
                @else
                <div class="inventory-table-wrap" data-sales-results>
                    <table class="inventory-table">
                        <thead>
                            <tr>
                                @if ($kind === 'categories')
                                    <th scope="col">Department</th>
                                    <th scope="col">Category</th>
                                    <th scope="col">Subcategory</th>
                                @else
                                    <th scope="col">Name</th>
                                @endif
                                @if ($definition['sellable'] ?? false)
                                    <th scope="col">SKU or barcode</th>
                                    <th scope="col">Price (IDR)</th>
                                @endif
                                @if ($kind === 'items')
                                    <th scope="col">Total stock</th>
                                @elseif ($kind === 'attributes')
                                    <th scope="col">Value</th>
                                @elseif ($kind === 'price-tiers')
                                    <th scope="col">Discount</th>
                                    <th scope="col">Status</th>
                                @elseif ($kind === 'pricing-rules')
                                    <th scope="col">Method</th>
                                    <th scope="col">Priority</th>
                                    <th scope="col">Status</th>
                                @elseif ($kind === 'price-rules')
                                    <th scope="col">Discount</th>
                                    <th scope="col">Schedule</th>
                                    <th scope="col">Status</th>
                                @elseif ($kind === 'label-designs')
                                    <th scope="col">Size</th>
                                @endif
                                @if ($kind === 'label-designs') <th scope="col">Actions</th> @endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($records as $record)
                                <tr @class(['inventory-linked-row' => $mayEdit || $kind === 'items'])>
                                    @if ($kind === 'categories')
                                        @php
                                            $segments = $categorySegments->get($record->id, [$record->name]);
                                            $columns = [$segments[0], $segments[1] ?? null, implode(' › ', array_slice($segments, 2))];
                                        @endphp
                                        @foreach ($columns as $level => $label)
                                            @if ($level === min(count($segments) - 1, 2))
                                                <th scope="row">
                                                    @if ($mayEdit)
                                                        <a class="inventory-row-link" data-record-edit aria-haspopup="dialog" href="{{ route("admin.inventory.$kind.edit", $record) }}">{{ $label }}</a>
                                                    @else
                                                        {{ $label }}
                                                    @endif
                                                </th>
                                            @else
                                                <td>{{ $label ?: '—' }}</td>
                                            @endif
                                        @endforeach
                                    @else
                                        <th scope="row">
                                            @if ($kind === 'items')
                                                @php
                                                    $stock = \App\Operations\StockLedger::totalOnHand($record);
                                                    $editUrl = $mayEdit ? route('admin.inventory.items.edit', $record) : null;
                                                    $adjustUrl = $mayAdjust ? route('admin.stock-counts', ['item' => $record->id, 'movement' => 'adjust']) : null;
                                                    $historyUrl = $stockActions ? route('admin.stock-counts', ['item' => $record->id, 'movement' => 'history']) : null;
                                                @endphp
                                                <a class="inventory-row-link" aria-haspopup="dialog"
                                                    data-item-workspace data-item-code="{{ $record->code }}"
                                                    data-item-category="{{ $record->targets->pluck('name')->join(', ') }}"
                                                    data-item-price="Rp {{ number_format($record->price, 0, ',', '.') }}"
                                                    data-item-stock="{{ trim($stock.' '.($record->details['unit'] ?? '')) }}"
                                                    @if ($editUrl) data-item-edit="{{ $editUrl }}" @endif
                                                    @if ($adjustUrl) data-item-adjust="{{ $adjustUrl }}" @endif
                                                    @if ($historyUrl) data-item-history="{{ $historyUrl }}" @endif
                                                    href="{{ $editUrl ?? $historyUrl ?? '#' }}">{{ $record->name }}</a>
                                            @elseif ($mayEdit)
                                                <a class="inventory-row-link" data-record-edit aria-haspopup="dialog" href="{{ route("admin.inventory.$kind.edit", $record) }}">{{ $record->name }}</a>
                                            @else
                                                {{ $record->name }}
                                            @endif
                                        </th>
                                    @endif
                                    @if ($definition['sellable'] ?? false)
                                        <td>{{ $record->code }}</td>
                                        <td>{{ number_format($record->price, 0, ',', '.') }}</td>
                                    @endif
                                    @if ($kind === 'items')
                                        <td>{{ $stock }} {{ $record->details['unit'] ?? '' }}</td>
                                    @elseif ($kind === 'attributes')
                                        <td>{{ $record->details['value'] }}</td>
                                    @elseif ($kind === 'price-tiers')
                                        <td>{{ $record->details['discount_percent'] }}%</td>
                                        <td>{{ $record->details['enabled'] ? 'Enabled' : 'Disabled' }}</td>
                                    @elseif ($kind === 'pricing-rules')
                                        <td>{{ $record->details['method'] === 'margin' ? $record->details['value'].'% margin' : 'Rp '.number_format($record->details['value'], 0, ',', '.').' profit per unit' }}</td>
                                        <td>{{ $record->details['priority'] }}</td>
                                        <td>{{ $record->details['enabled'] ? 'Enabled' : 'Disabled' }}</td>
                                    @elseif ($kind === 'price-rules')
                                        <td>{{ $record->details['discount_type'] === 'percent' ? $record->details['amount'].'%' : 'Rp '.number_format($record->details['amount'], 0, ',', '.') }}</td>
                                        <td>
                                            @php($rule = $record->details)
                                            @if (!empty($rule['starts_on']) || !empty($rule['ends_on']))
                                                {{ $rule['starts_on'] ?? 'Any start' }} → {{ $rule['ends_on'] ?? 'No end' }}
                                                <br>
                                            @endif
                                            @if (empty($rule['weekdays']))
                                                Every day
                                            @else
                                                {{ implode(', ', array_intersect_key($definition['weekdays'], array_flip($rule['weekdays']))) }}
                                            @endif
                                        </td>
                                        <td>{{ $record->details['enabled'] ? 'Enabled' : 'Disabled' }}</td>
                                    @elseif ($kind === 'label-designs')
                                        <td>{{ $record->details['width'] }} × {{ $record->details['height'] }} mm</td>
                                    @endif
                                    @if ($kind === 'label-designs')
                                        <td><a class="inventory-row-action" href="{{ route('admin.inventory.label-designs.print', $record) }}">Print labels</a></td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="{{ 1 + (($definition['sellable'] ?? false) ? 2 : 0) + match ($kind) { 'categories' => 2, 'items', 'attributes' => 1, 'price-rules', 'pricing-rules' => 3, 'label-designs', 'price-tiers' => 2, default => 0 } }}">{{ $search !== '' ? 'No matching records.' : 'No records yet.' }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @endif

                @if ($records->previousPageUrl() || $records->nextPageUrl())
                    <nav class="inventory-inline inventory-pagination" aria-label="Pagination">
                        @if ($records->previousPageUrl()) <a href="{{ $records->previousPageUrl() }}">Previous</a> @endif
                        @if ($browseCategories) <span>Page {{ $records->currentPage() }} of {{ $records->lastPage() }}</span> @endif
                        @if ($records->nextPageUrl()) <a href="{{ $records->nextPageUrl() }}">Next</a> @endif
                    </nav>
                @endif
                @endfragment
            </div>
        </div>
        <p class="inventory-feedback" data-feedback-tone="success" data-record-status role="status" hidden></p>
        @include('admin.operations.row-dialog')
    </section>
@endsection
