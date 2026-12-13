<div class="inventory-table-wrap" data-sales-results data-category-table data-csrf="{{ csrf_token() }}">
    @if ($mayEdit)
    <p>Drag a category onto its new parent. Use Edit to choose a parent on another page or to move a category without dragging.</p>
    <button class="inventory-secondary" type="button" data-category-root>Drop here to move to top level</button>
    @endif
    <p role="status" data-category-message hidden></p>
    <table class="inventory-table">
        <thead>
            <tr>
                <th scope="col">Name</th>
                <th scope="col">Category type</th>
                <th scope="col">Parent</th>
                @if ($mayEdit)<th scope="col">Action</th>@endif
            </tr>
        </thead>
        <tbody>
            @forelse ($records as $category)
                @php
                    $lineage = $categoryLineages->get($category->id, []);
                    $depth = max(0, count($lineage) - 1);
                    $segments = $categorySegments->get($category->id, []);
                @endphp
                <tr data-category-id="{{ $category->id }}" data-lineage="{{ implode(',', $lineage) }}"
                    data-move-url="{{ route('admin.inventory.categories.update', $category) }}">
                    <th scope="row">
                        <span style="margin-inline-start: {{ min($depth, 12) }}rem">
                            @if ($mayEdit)<span draggable="true" data-category-handle style="cursor: grab" aria-hidden="true">⠿</span>@endif
                            {{ $category->name }}
                        </span>
                    </th>
                    <td>{{ match ($depth) { 0 => 'Department', 1 => 'Category', default => 'Subcategory' } }}</td>
                    <td>{{ $depth ? ($segments[$depth - 1] ?? '—') : '—' }}</td>
                    @if ($mayEdit)<td><a data-record-edit aria-haspopup="dialog" aria-label="Edit {{ $category->name }}"
                           href="{{ route('admin.inventory.categories.edit', $category) }}">Edit</a></td>@endif
                </tr>
            @empty
                <tr><td colspan="{{ $mayEdit ? 4 : 3 }}">No categories yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
