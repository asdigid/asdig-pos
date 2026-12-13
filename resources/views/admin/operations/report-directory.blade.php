@php
    $directory = [
        'Custom Report' => ['admin.reports' => 'View summary'],
        'Gross Profit' => ['admin.reports.profit' => 'View report'],
        'Audit Trail' => ['admin.reports.activity' => 'View transaction activity'],
        'Inventory Reports' => ['admin.reports.inventory' => 'View inventory summary', 'admin.reports.restock' => 'View restock suggestions'],
        'Closeout' => ['admin.register-shifts' => 'View cashier shifts'],
        'Registers' => ['admin.register-shifts' => 'View cashier shifts'],
        'Sales' => ['admin.sales' => 'View records'],
        'Voided Sales' => ['admin.sales' => 'View records'],
        'Suspended Sales' => ['admin.register' => 'View held orders'],
        'Appointments' => ['admin.appointments' => 'View records'],
        'Categories' => ['admin.inventory.categories' => 'View records'],
        'Customers' => ['admin.customers.customers' => 'View records'],
        'Deliveries' => ['admin.deliveries' => 'View records'],
        'Discounts' => ['admin.inventory.price-rules' => 'View rules'],
        'Employees' => ['admin.employees' => 'View records'],
        'Expenses' => ['admin.expenses' => 'View records'],
        'Gift Cards' => ['admin.gift-cards' => 'View records'],
        'Invoices' => ['admin.invoices.customers' => 'Receivables', 'admin.invoices.suppliers' => 'Payables'],
        'Item Kits' => ['admin.inventory.item-kits' => 'View records'],
        'Items' => ['admin.inventory.items' => 'View records'],
        'Manufacturers' => ['admin.inventory.manufacturers' => 'View records'],
        'Pricing Rules' => ['admin.inventory.pricing-rules' => 'View rules'],
        'Receiving' => ['admin.receiving' => 'View records'],
        'Suppliers' => ['admin.suppliers' => 'View records'],
        'Tags' => ['admin.inventory.tags' => 'View records'],
        'Work Orders' => ['admin.work-orders' => 'View records'],
        'Commission' => [],
        'Payments' => ['admin.reports.payments' => 'View report'],
        'Profit and Loss' => [],
        'Taxes' => [],
        'Tiers' => [],
    ];
@endphp

<section class="inventory-panel" data-report-directory>
    <h2>Report directory</h2>
    <div class="inventory-inline" data-report-filters hidden>
        @foreach (['all' => 'All', 'favorites' => 'Favorites', 'recent' => 'Recent', 'popular' => 'Popular'] as $key => $label)
            <button type="button" class="inventory-secondary" data-report-filter="{{ $key }}"
                aria-pressed="{{ $key === 'all' ? 'true' : 'false' }}">{{ $label }}</button>
        @endforeach
    </div>
    <p data-report-empty role="status" hidden>No reports in this view yet.</p>
    <div class="inventory-table-wrap">
        <table class="inventory-table">
            <thead><tr><th scope="col">Report area</th><th scope="col">Open</th><th scope="col">Favorite</th></tr></thead>
            <tbody>
                @foreach ($directory as $label => $targets)
                    @php
                        $links = [];
                        foreach ($targets as $target => $caption) {
                            if (str_starts_with($target, '#')) {
                                $links[$target] = $caption;
                            } elseif (\Illuminate\Support\Facades\Route::has($target) && \App\Auth\RolePermissions::adminRoute(auth()->user(), $target)) {
                                $params = match ($label) {
                                    'Voided Sales' => ['status' => 'voided'],
                                    default => [],
                                };
                                $links[route($target, $params)] = $caption;
                            }
                        }
                    @endphp
                    @continue($targets !== [] && $links === [])
                    <tr data-report="{{ $label }}">
                        <th scope="row">{{ $label }}</th>
                        <td>
                            @if ($links === []) <span class="pos-muted">Report unavailable</span> @endif
                            @foreach ($links as $url => $caption)
                                @unless ($loop->first) · @endunless
                                <a href="{{ $url }}" data-report-open>{{ $caption }}</a>
                            @endforeach
                        </td>
                        <td>@if ($links !== [])<button type="button" class="inventory-secondary" data-report-favorite
                            aria-label="Favorite {{ $label }}" aria-pressed="false" hidden>☆</button>@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
<script src="{{ asset('js/asdig-report-directory.js') }}" defer></script>
