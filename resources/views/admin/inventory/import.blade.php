@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'inventory_status'])
    <section class="inventory-panel inventory-form-panel">
        <div class="inventory-inline">
            <a href="{{ route("admin.inventory.$kind") }}">Back to {{ config("pos.admin_menu.inventory.children.$kind") }}</a>
            @unless ($update)
            <a href="{{ route("admin.inventory.$kind.import-template", ['format' => 'xlsx']) }}" download>Download Excel template</a>
            <a href="{{ route("admin.inventory.$kind.import-template", ['format' => 'xlsx', 'sample' => 1]) }}" download>Download Excel sample</a>
            <a href="{{ route("admin.inventory.$kind.import-template") }}" download>Download CSV template</a>
            @endunless
        </div>
        @if ($update)
            <form action="{{ route('admin.inventory.items.bulk-export') }}" method="get" class="inventory-inline">
                @if ($batches > 1)
                    <label>Excel batch <input type="number" name="batch" min="1" max="{{ $batches }}" value="1" required></label>
                    <span>{{ $batches }} batches of up to {{ $rowLimit }} items</span>
                @endif
                <button type="submit">Export items to Excel</button>
            </form>
            <p>Keep the SKU in <code>code</code>. Change <code>price</code>, <code>pricing_cost</code>, or <code>category</code>. Blank cells leave the corresponding value unchanged. Stock adjustments use Stock Counts.</p>
        @else
        <p>Use the Excel sample as a guide and enter your own records in the blank template. Upload an Excel (.xlsx) or CSV UTF-8 file. For Excel, the importer reads the first worksheet and expects cell values. Keep the first row as the column headers. Import up to {{ $rowLimit }} records per file.</p>
        <p>This import adds new records. If a row is invalid or duplicates an existing record, the entire file is rejected and the error identifies the row to correct.</p>
        @endif
        <form action="{{ $update ? route('admin.inventory.items.bulk-update-store') : route("admin.inventory.$kind.import-store") }}" method="post"  enctype="multipart/form-data" class="inventory-inline" data-inventory-import>
            @csrf
            @if ($update)<input type="hidden" name="fingerprint" value="">@endif
            <label>Excel or CSV file <input type="file" name="file" accept=".xlsx,.csv,text/csv" required></label>
            <button type="button" data-import-preview>Preview import</button>
            <button type="submit" data-import-confirm hidden>{{ $update ? 'Apply updates' : 'Import records' }}</button>
        </form>
        <p role="status" data-import-status></p>
        <p role="alert" class="inventory-feedback" data-feedback-tone="error" data-import-error hidden></p>
        <div class="inventory-table-wrap" data-import-results hidden>
            <table class="inventory-table">
                <thead><tr><th scope="col">Row</th><th scope="col">Name</th><th scope="col">SKU or barcode</th>@if ($update)<th scope="col">Changes</th>@endif</tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </section>

    @if ($update)
        <section class="inventory-panel">
            <h2>Recent item updates</h2>
            @forelse ($history as $entry)
                <details>
                    <summary>{{ $entry->occurred_on }} · {{ $entry->user?->name ?? '—' }} · {{ count($entry->details['items']) }} items</summary>
                    <ul>
                        @foreach ($entry->details['items'] as $item)
                            <li>{{ $item['code'] }} · {{ $item['name'] }}
                                <ul>
                                    @foreach ($item['changes'] as $field => $change)
                                        <li>{{ ['price' => 'Price', 'pricing_cost' => 'Cost', 'category' => 'Category'][$field] }}
                                            · {{ $change['from'] ?? '—' }} → {{ $change['to'] }}</li>
                                    @endforeach
                                </ul>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @empty
                <p>No bulk item updates yet.</p>
            @endforelse
        </section>
    @else
    <section class="inventory-panel">
        <h2>CSV columns</h2>
        <p><code>{{ implode(', ', $headers) }}</code></p>
        <ul>
            @if ($definition['sellable'] ?? false)
                <li><code>code</code> is the SKU or barcode. Set its spreadsheet column to Text before entering codes with leading zeroes. Use whole rupiah for <code>price</code> and cost.</li>
                <li><code>register_mode</code> accepts <code>both</code>, <code>retail</code>, or <code>cafe</code>. Blank uses both.</li>
            @endif
            @if ($kind === 'items')
                <li><code>stock</code> is opening unassigned stock. Enter <code>0</code> if you will set outlet quantities through Stock Counts.</li>
                <li>Import categories, manufacturers, and other linked records before importing items. Items must use a final category in the branch.</li>
            @elseif ($kind === 'categories')
                <li>Leave <code>parent_category</code> blank for a department. List parents before children in the file. Use a full path such as <code>Health &gt; First Aid</code> when a name occurs in more than one branch.</li>
            @elseif ($kind === 'item-kits')
                <li>Import the component items first. Enter each component as SKU and quantity, for example <code>SKU001:2|SKU002:1</code>.</li>
            @elseif ($kind === 'price-rules')
                <li>Use weekday numbers <code>1</code> for Monday through <code>7</code> for Sunday, separated by <code>|</code>. Leave blank to apply every day.</li>
            @endif
            @if (!empty($definition['links']))
                <li>Use exact names for linked records, category paths separated by <code>&gt;</code>, and SKUs for products. Separate multiple values with <code>|</code>. An attribute can use <code>Size=Large</code> to distinguish it from another attribute of the same name.</li>
            @endif
            <li>Use <code>yes</code> or <code>no</code> for checkbox fields and <code>YYYY-MM-DD</code> for dates.</li>
        </ul>
    </section>
    @endif
@endsection
