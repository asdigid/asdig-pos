@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'operation_status'])
    <section class="inventory-panel inventory-form-panel">
        <h2>{{ $record->exists ? 'Edit' : 'Add' }} {{ $module['singular'] }}</h2>
        <form action="{{ $record->exists ? route("$routeBase.update", $record) : route("$routeBase.store") }}" method="post" @if ($kind === 'suppliers') enctype="multipart/form-data" @endif data-record-modal-form>
            @csrf
            @if ($record->exists)
                @method('PUT')
            @else
                <input type="hidden" name="submission_token" value="{{ is_string(old('submission_token')) ? old('submission_token') : $submissionToken }}">
            @endif

            <div class="inventory-fields">
                @include('admin.operations.field', ['field' => 'title', 'spec' => [$kind === 'suppliers' ? 'Company name' : 'Name', 'text', 'required'], 'value' => $record->title])

                @if (isset($module['date']))
                    @include('admin.operations.field', ['field' => 'occurred_on', 'spec' => [$module['date'], 'date', 'required'], 'value' => $record->occurred_on ?? now(config('inventory.timezone'))->toDateString()])
                @endif

                @if (isset($module['money']))
                    @include('admin.operations.field', ['field' => 'amount', 'spec' => [$module['money'], 'number', 'required'], 'value' => $record->amount])
                @endif

                @if (isset($module['customer']))
                    @php
                        $customerChoices = $customers->pluck('name', 'id');
                        if ($record->customer?->trashed()) {
                            $customerChoices->put($record->customer_id, $record->customer->name.' (archived)');
                        }
                    @endphp
                    @include('admin.operations.field', ['field' => 'customer_id', 'spec' => ['Customer', 'select', $module['customer']], 'value' => $record->customer_id, 'choices' => $customerChoices])
                @endif

                @if ($module['location'] ?? false)
                    @include('admin.operations.field', ['field' => 'location_id', 'spec' => ['Location', 'select', $kind === 'purchase-orders' ? 'required' : 'nullable'], 'value' => $record->exists ? $record->location_id : ($kind === 'purchase-orders' ? (request()->integer('outlet') ?: $settings['default_location']) : $settings['default_location']), 'choices' => $locations->pluck('title', 'id')])
                @endif

                @if (isset($module['related']))
                    @include('admin.operations.field', [
                        'field' => 'related_id', 'spec' => [$module['related'][0], 'select', $module['related'][2]], 'value' => $record->related_id,
                        'choices' => $related->mapWithKeys(fn ($link) => [$link->id => $link->title.($module['related'][1] === 'sales' ? ' · '.$link->reference : '')]),
                    ])
                @endif

                @foreach ($module['fields'] ?? [] as $field => $spec)
                    @unless ($kind === 'roles' && $field === 'manage_register_stock')
                        @include('admin.operations.field', ['value' => $record->details[$field] ?? ($field === 'payment_method' ? $settings['default_payment'] : null), 'choices' => $spec[3] ?? []])
                    @endunless
                @endforeach

                @if ($kind === 'employees')
                    @include('admin.operations.field', ['field' => 'email', 'spec' => ['Login email', 'email', 'required'], 'value' => $record->user?->email])
                    @php
                        $selectedRole = $record->user?->custom_role_id ? 'custom:'.$record->user->custom_role_id : ($record->user?->accessRole() ?? 'staff');
                    @endphp
                    <div>
                        <label>Access role
                            <select name="role" required aria-describedby="employee-role-help">
                                @foreach (\App\Models\User::ACCESS_ROLES as $role => $label)
                                    <option value="{{ $role }}" @selected(old('role', $selectedRole) === $role)>{{ $label }}</option>
                                @endforeach
                                @foreach ($customRoles as $customRole)
                                    <option value="custom:{{ $customRole->id }}" @selected(old('role', $selectedRole) === 'custom:'.$customRole->id)>{{ $customRole->title }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div id="employee-role-help" class="pos-muted employee-role-help">
                            <div><strong>Staff</strong> starts with register sales and customer returns.</div>
                            <div><strong>Supervisor</strong> also starts with access to edit held orders.</div>
                            <div><strong>Manager</strong> also starts with access to stock transactions, counts, and transfers.</div>
                            <div><a href="{{ route('admin.roles') }}">Open Role setup</a> to see and configure module permissions.</div>
                            <div><strong>Owner (Admin)</strong> has full access to the register and admin workspace, including reports, employees, and settings.</div>
                        </div>
                    </div>
                    <label>{{ $record->exists ? 'New password (optional)' : 'Password' }}
                        <input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" @required(! $record->exists)>
                    </label>
                    <label>Confirm password
                        <input type="password" name="password_confirmation" autocomplete="new-password" @required(! $record->exists)>
                    </label>
                @endif

                @if (isset($module['lines']))
                    @php
                        $lines = old('lines');
                        if ($kind === 'purchase-orders' && $lines === null) {
                            $lines = $record->exists ? $record->lines->map(fn ($line) => [
                                'item' => $line->inventory_record_id, 'quantity' => $line->quantity, 'cost' => $line->unit_price,
                            ])->all() : (request()->integer('item') > 0 ? [[
                                'item' => request()->integer('item'), 'quantity' => max(1, min(999999, request()->integer('quantity'))),
                            ]] : []);
                        }
                    @endphp
                    <fieldset class="inventory-component-list" data-inventory-components data-row-limit="50">
                        <legend>{{ match ($module['lines']) { 'sale' => 'Products sold', 'purchase' => 'Items ordered', default => 'Items received' } }}</legend>
                        @if ($products->isEmpty())
                            <p><a href="{{ route('admin.inventory.items.create') }}">Add an inventory item</a> before posting this transaction.</p>
                        @else
                            <div data-component-rows>
                                @foreach (is_array($lines) && $lines ? $lines : [[]] as $line)
                                    @include('admin.operations.line', ['index' => $loop->index, 'line' => is_array($line) ? $line : []])
                                @endforeach
                            </div>
                            <template data-component-template>
                                @include('admin.operations.line', ['index' => 'INDEX', 'line' => []])
                            </template>
                            <button type="button" class="inventory-secondary" data-component-add hidden>Add line</button>
                        @endif
                    </fieldset>
                    @if ($module['lines'] === 'sale')
                        @include('admin.operations.field', ['field' => 'gift_code', 'spec' => ['Gift card code (for gift card payments)', 'text', 'nullable'], 'value' => null])
                    @endif
                @endif

                @include('admin.operations.field', ['field' => 'notes', 'spec' => ['Internal notes', 'textarea', 'nullable'], 'value' => $record->details['notes'] ?? null])
                @if ($kind === 'suppliers')
                    <fieldset class="inventory-component-list">
                        <legend>Image and attachments</legend>
                        @include('admin.operations.supplier-files')
                        <div class="inventory-fields">
                            <label>Supplier image
                                <input type="file" name="supplier_image" accept="image/jpeg,image/png,image/webp">
                            </label>
                            <label>Attachments (up to five per supplier)
                                <input type="file" name="supplier_files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.txt,.docx,.xlsx">
                            </label>
                        </div>
                    </fieldset>
                @endif
            </div>

            @if ($kind === 'roles')
                <input type="hidden" name="permission_matrix" value="1">
                <h3>Module permissions</h3>
                <p>View grants access to the module. Clearing it removes the other permissions for that module.</p>
                @include('admin.roles.matrix', ['permissions' => old('permission_matrix')
                    ? (array) old('permissions', [])
                    : (\App\Auth\RolePermissions::customMatrix($record->details))])
            @endif

            <div class="inventory-inline">
                <button type="submit">{{ isset($module['lines']) && $kind !== 'purchase-orders' ? 'Post' : 'Save' }} {{ $module['singular'] }}</button>
                <a href="{{ $record->exists ? route("$routeBase.show", $record) : route($routeBase) }}" data-record-edit-cancel>Cancel</a>
                @if ($record->exists && request()->header('X-Admin-Fragment') === 'edit-form')
                    <a href="{{ route("$routeBase.show", $record) }}" data-sale-view>View details</a>
                @endif
            </div>
        </form>
    </section>
@endsection
