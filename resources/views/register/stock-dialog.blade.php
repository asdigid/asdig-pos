<dialog class="register-card register-stock-dialog" data-register-stock-dialog
    data-store-url="{{ route(auth()->user()->can('manage-register-stock') ? 'register.stock.store' : 'register.returns.store') }}"
    data-source-url="{{ route(auth()->user()->can('manage-register-stock') ? 'register.stock.source' : 'register.returns.source') }}" aria-labelledby="register-stock-title">
    <form id="register-stock-form" data-register-stock-form>
        <div class="register-card-heading">
            <h2 id="register-stock-title">Stock transaction</h2>
            <button class="register-secondary" type="button" data-stock-close>Close</button>
        </div>
        <div data-stock-editor>
            <label data-stock-type>Transaction type
                <select name="type">
                    @can('manage-register-stock')
                        @if (auth()->user()->hasModulePermission('register-stock', 'receive-stock'))
                            <option value="receiving">Receive stock</option>
                        @endif
                        @if ($store['allow_unverified_returns'] && auth()->user()->hasModulePermission('register-stock', 'unverified-return'))
                            <option value="customer-return">Customer return without receipt</option>
                        @endif
                        @if (auth()->user()->hasModulePermission('register-stock', 'supplier-return'))
                            <option value="supplier-return">Return to supplier</option>
                        @endif
                    @endcan
                    <option value="verified-return">Verified customer return</option>
                </select>
            </label>
            <label data-stock-supplier>Supplier
                <select name="supplier">
                    <option value="">Select a supplier</option>
                    @foreach ($stockSuppliers as $supplier)
                        <option value="{{ $supplier->id }}">{{ $supplier->title }}</option>
                    @endforeach
                </select>
            </label>
            <div data-stock-source hidden>
                <label>Transaction reference</label>
                <div class="register-inline">
                    <input name="reference" aria-label="Transaction reference" maxlength="80">
                    <button type="button" class="register-secondary" data-stock-lookup>Find transaction</button>
                </div>
            </div>
            <div data-stock-product>
                <label>Find inventory item
                    <input type="search" data-stock-search maxlength="96" autocomplete="off">
                </label>
                <button type="button" class="register-secondary" data-stock-find>Find</button>
                <div class="register-stock-lines" data-stock-results></div>
            </div>
            <div data-return-found hidden>
                <p data-return-receipt></p>
                <button type="button" data-return-process hidden>Process return</button>
                <div class="register-inline" data-return-mode-options>
                    <button type="button" class="register-secondary" data-return-partial aria-pressed="false">Partial return</button>
                    <button type="button" class="register-secondary" data-return-total aria-pressed="false">Total return</button>
                </div>
            </div>
            <p data-return-instructions hidden>Select items to return and adjust their quantities.</p>
            <div data-return-columns hidden>@include('register.line-columns')</div>
            <div class="register-stock-lines" data-stock-lines></div>
        </div>
        <section data-return-review hidden aria-labelledby="return-review-title">
            <h3 id="return-review-title" tabindex="-1">Review return</h3>
            <p data-return-review-reference></p>
            <div class="register-held-table-wrap">
                <table class="register-held-table">
                    <thead><tr><th scope="col">Item</th><th scope="col">Return qty</th><th scope="col">Unit return value</th><th scope="col">Amount</th></tr></thead>
                    <tbody data-return-review-items></tbody>
                </table>
            </div>
            <p data-return-review-amount></p>
            <button type="button" class="register-secondary" data-return-edit>Edit return</button>
        </section>
        <aside data-stock-action-panel>
            <div data-return-register-summary hidden>
                <h3>Return summary</h3>
                <dl>
                    <div><dt>Customer</dt><dd data-return-register-customer></dd></div>
                    <div><dt>Original payment</dt><dd data-return-register-payment></dd></div>
                    <div><dt>Quantity</dt><dd data-return-register-quantity></dd></div>
                    <div><dt>Return total</dt><dd data-return-register-total></dd></div>
                    <div data-return-register-credit-row hidden><dt>Invoice credit</dt><dd data-return-register-credit></dd></div>
                    <div><dt>Refund</dt><dd data-return-register-refund></dd></div>
                </dl>
            </div>
            <div data-stock-form-fields>
                <label data-stock-notes>Notes or return reason
                    <textarea name="notes" maxlength="1000" rows="2"></textarea>
                </label>
                <div data-stock-refund-options hidden>
                    <label>External refund reference, if applicable <input name="refund_reference" maxlength="150"></label>
                    <label data-stock-exchange-option><input type="checkbox" name="exchange"> Use current cart as replacement items</label>
                    <p data-stock-exchange-summary hidden></p>
                </div>
            </div>
            <p role="status" data-stock-status></p>
            <button type="submit" data-stock-submit>Post transaction</button>
        </aside>
    </form>
</dialog>
