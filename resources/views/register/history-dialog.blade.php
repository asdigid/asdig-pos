<dialog class="register-held-dialog" data-register-history-dialog aria-labelledby="register-history-title">
    <div class="register-card-heading">
        <h2 id="register-history-title" tabindex="-1">Recent transactions</h2>
        <form method="dialog"><button type="submit" class="register-secondary">Close</button></form>
    </div>
    <div data-register-history-list>
        <form data-register-history-search>
            <input type="hidden" name="kind" value="all">
            <fieldset class="register-history-types">
                <legend>Transaction type</legend>
                @foreach (['sales' => 'Sales', 'customer-return' => 'Returns', 'quotations' => 'Quotations'] as $value => $label)
                    <label>
                        <input type="checkbox" name="types[]" value="{{ $value }}" checked>
                        <span>{{ $label }}</span>
                        <small aria-hidden="true">Selected</small>
                    </label>
                @endforeach
            </fieldset>
            <div class="register-history-filters">
                <input type="search" name="q" maxlength="100" aria-label="Receipt or customer" placeholder="Receipt or customer">
                <input type="date" name="date" aria-label="Sale or quotation date">
                <button type="submit" class="register-secondary">Search</button>
            </div>
        </form>
        <p data-register-history-status role="status"></p>
        <div class="register-held-table-wrap">
            <table class="register-held-table register-history-table">
                <thead><tr><th scope="col">Reference</th><th scope="col">Type</th><th scope="col">Customer</th><th scope="col">Table</th><th scope="col">Serving no.</th><th scope="col">Date</th><th scope="col">Amount</th><th scope="col">Actions</th></tr></thead>
                <tbody data-register-history-rows></tbody>
            </table>
        </div>
        <div class="register-inline">
            <button type="button" class="register-secondary" data-register-history-prev disabled>Previous</button>
            <button type="button" class="register-secondary" data-register-history-next disabled>Next</button>
        </div>
    </div>
    <section id="register-history-transaction" data-register-history-transaction hidden aria-labelledby="register-history-detail-title">
        <div class="register-card-heading">
            <h2 id="register-history-detail-title" tabindex="-1">Transaction details</h2>
            <button type="button" class="register-secondary" data-register-history-back>Close details</button>
        </div>
        <p data-register-transaction-status role="status"></p>
        <div data-register-transaction-content></div>
    </section>
</dialog>
<dialog class="register-save-order-dialog" data-register-active-sale aria-labelledby="register-active-sale-title">
    <h2 id="register-active-sale-title">Sale in progress</h2>
    <p data-register-active-message>Complete or hold the current sale before opening this transaction.</p>
    <p data-register-active-sale-error role="status" hidden></p>
    <div class="register-inline register-active-sale-actions">
        <button type="button" class="register-secondary" data-register-active-back autofocus>Back</button>
        <button type="button" class="register-secondary" data-register-active-hold>Hold and open</button>
        <button type="button" data-register-active-complete>Complete sale</button>
    </div>
</dialog>
<dialog class="register-save-order-dialog" data-register-shift-dialog aria-labelledby="register-shift-title">
    <div class="register-card-heading">
        <h2 id="register-shift-title">Cashier shift</h2>
        <form method="dialog"><button type="submit" class="register-secondary">Close</button></form>
    </div>
    <p data-register-shift-summary></p>
    <ul data-register-shift-movements></ul>
    <form data-register-shift-form>
        <label>Action <select name="action"></select></label>
        <label><span data-register-shift-amount-label>Amount (IDR)</span><input name="amount" type="number" inputmode="numeric" min="0" max="999999999" required></label>
        <label data-register-shift-note>Reason <input name="note" maxlength="150"></label>
        <p data-register-shift-error role="status"></p>
        <button type="submit" disabled>Save</button>
    </form>
</dialog>

<dialog class="register-held-dialog register-history-receipt" data-history-receipt-dialog aria-labelledby="history-receipt-title">
    <div class="register-card-heading">
        <h2 id="history-receipt-title">Receipt preview</h2>
        <form method="dialog"><button type="submit" class="register-secondary">Back</button></form>
    </div>
    <p role="status" data-history-receipt-status></p>
    <div data-history-receipt-content></div>
    <a class="register-secondary" data-history-print-receipt target="_blank" rel="noopener" hidden>Print receipt</a>
</dialog>
