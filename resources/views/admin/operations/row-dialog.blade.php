<dialog class="inventory-panel sale-detail-dialog" aria-labelledby="sale-detail-title">
    <div class="inventory-toolbar">
        <h2 id="sale-detail-title">Sale details</h2>
        <button type="button" class="inventory-secondary" data-sale-close autofocus>Close</button>
    </div>
    @if (($kind ?? null) === 'items')
        <nav class="item-workspace-tabs" aria-label="Item views" data-item-tabs hidden>
            <button type="button" data-item-overview-tab>
                <x-admin-icon name="items" /> Overview
            </button>
            <a data-item-action="edit" href="#"><x-admin-icon name="item-edit" /> Edit Item</a>
            <a data-item-action="adjust" href="#"><x-admin-icon name="item-adjust" /> Update Inventory</a>
            <a data-item-action="history" href="#"><x-admin-icon name="item-history" /> Item History</a>
        </nav>
        <section data-item-overview hidden>
            <dl class="item-workspace-summary">
                <div><dt>SKU or barcode</dt><dd data-item-summary="code"></dd></div>
                <div><dt>Category</dt><dd data-item-summary="category"></dd></div>
                <div><dt>Selling price</dt><dd data-item-summary="price"></dd></div>
                <div><dt>Total stock</dt><dd data-item-summary="stock"></dd></div>
            </dl>
        </section>
    @endif
    <p data-sale-detail-status role="status" hidden></p>
    <p class="inventory-feedback" data-feedback-tone="error" data-sale-detail-error role="alert" hidden></p>
    <div data-sale-detail-content></div>
</dialog>
<dialog class="inventory-panel admin-receipt-dialog" aria-labelledby="sale-receipt-title" data-sale-receipt-dialog>
    <div class="inventory-toolbar">
        <h2 id="sale-receipt-title">Sales receipt</h2>
        <button type="button" class="inventory-secondary" data-sale-receipt-close autofocus>Close</button>
    </div>
    <iframe title="Sales receipt preview" data-sale-receipt-frame></iframe>
</dialog>
