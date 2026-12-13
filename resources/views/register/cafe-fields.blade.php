    <div class="register-cafe" data-register-cafe hidden>
        <label for="register-service">Service type
            <select id="register-service">
                <option value="dine-in">Dine in</option>
                <option value="takeaway">Takeaway</option>
            </select>
        </label>
        @php($cafeTables = App\Operations\StoreSettings::cafeTables($store['cafe_tables']))
        @php($sharedTables = App\Operations\StoreSettings::sharedTables($store['cafe_shared_tables'], $cafeTables))
        <div class="register-table-field" data-register-table-label>
            <div class="register-table-caption">
                <label for="register-table" id="register-table-field-label">Table</label>
                <span id="register-seat-status" data-register-seat-status role="status" hidden></span>
            </div>
            <select id="register-table" aria-describedby="register-seat-status" @disabled($cafeTables === [])>
                <option value="">{{ $cafeTables === [] ? 'No tables configured' : 'Select a table' }}</option>
                @foreach ($cafeTables as $tableName)
                    <option value="{{ $tableName }}" @isset($sharedTables[$tableName]) data-seats="{{ $sharedTables[$tableName] }}" @endisset>{{ $tableName }}</option>
                @endforeach
            </select>
            @if ($cafeTables === [])
                @if (auth()->user()->is_admin)
                    <a href="{{ route('admin.store-config') }}">Configure tables in Store settings</a>
                @else
                    <span>Ask an administrator to configure café tables.</span>
                @endif
            @endif
        </div>
        <div class="register-seating-controls" data-register-seating-controls hidden>
            <label data-register-guest-field hidden>Guests
                <input id="register-guests" type="number" min="1" max="99" step="1" inputmode="numeric">
            </label>
            <button type="button" class="register-secondary" data-register-refresh-seats>Refresh seats</button>
        </div>
        <dialog class="register-confirm-dialog" data-register-table-group-dialog aria-labelledby="register-table-group-title">
            <div class="register-card-heading">
                <h2 id="register-table-group-title"></h2>
            </div>
            <div class="register-held-actions" data-register-table-groups></div>
            <form method="dialog" class="register-inline register-table-group-footer">
                <button class="register-secondary" autofocus>Close</button>
            </form>
        </dialog>
    </div>
