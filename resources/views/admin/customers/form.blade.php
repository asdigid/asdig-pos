@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'customer_status'])
    <section class="inventory-panel inventory-form-panel">
        <form action="{{ $customer->exists ? route('admin.customers.customers.update', $customer) : route('admin.customers.customers.store') }}" method="post" enctype="multipart/form-data" data-record-modal-form>
            @csrf
            @if ($customer->exists)
                @method('PUT')
            @endif
            <div class="inventory-fields">
                @foreach ([
                    ['first_name', 'First name', 'text', 'given-name', 150],
                    ['last_name', 'Last name', 'text', 'family-name', 150],
                    ['company', 'Company', 'text', 'organization', 150],
                    ['email', 'Email', 'email', 'email', 254],
                    ['phone', 'Phone number', 'tel', 'tel', 40],
                    ['address_line_2', 'Address line 2', 'text', 'address-line2', 255],
                    ['city', 'City', 'text', 'address-level2', 100],
                    ['province', 'State / province', 'text', 'address-level1', 100],
                    ['postal_code', 'Postal code', 'text', 'postal-code', 20],
                    ['country', 'Country', 'text', 'country-name', 100],
                    ['account_number', 'Account number', 'text', 'off', 80],
                ] as [$field, $label, $type, $autocomplete, $length])
                    @php($value = old($field, $customer->profile[$field] ?? ($field === 'first_name' ? $customer->name : $customer->$field)))
                    <label>{{ $label }}
                        <input name="{{ $field }}" type="{{ $type }}" value="{{ is_string($value) ? $value : '' }}"
                            maxlength="{{ $length }}" autocomplete="{{ $autocomplete }}" @required($field === 'first_name')>
                    </label>
                @endforeach
                <label>Address line 1
                    <textarea name="address" rows="4" maxlength="1000" autocomplete="street-address">{{ is_string(old('address', $customer->address)) ? old('address', $customer->address) : '' }}</textarea>
                </label>
                <label>Payment terms
                    <select name="terms">
                        <option value="">None</option>
                        @foreach (['due-on-receipt' => 'Due on receipt', 'net-7' => 'Net 7', 'net-14' => 'Net 14', 'net-30' => 'Net 30', 'net-60' => 'Net 60', 'net-90' => 'Net 90'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('terms', $customer->profile['terms'] ?? null) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Comments
                    <textarea name="comments" rows="4" maxlength="2000">{{ is_string(old('comments', $customer->profile['comments'] ?? null)) ? old('comments', $customer->profile['comments'] ?? null) : '' }}</textarea>
                </label>
                <label>Message to show at the register
                    <textarea name="sale_message" rows="3" maxlength="500">{{ is_string(old('sale_message', $customer->profile['sale_message'] ?? null)) ? old('sale_message', $customer->profile['sale_message'] ?? null) : '' }}</textarea>
                </label>
                <label>Price tier
                    <select name="price_tier_id">
                        <option value="">Standard pricing</option>
                        @foreach ($priceTiers as $tier)
                            <option value="{{ $tier->id }}" @selected((string) old('price_tier_id', $customer->profile['price_tier_id'] ?? '') === (string) $tier->id)>
                                {{ $tier->name }}{{ $tier->details['enabled'] ? '' : ' (disabled)' }}
                            </option>
                        @endforeach
                    </select>
                </label>
                <label>Internal notes
                    <textarea name="notes" rows="4" maxlength="2000">{{ is_string(old('notes', $customer->notes)) ? old('notes', $customer->notes) : '' }}</textarea>
                </label>
                <details class="inventory-component-list" @if (!empty($customer->profile['additional_phones'])) open @endif>
                    <summary>Additional phone numbers</summary>
                    <div class="inventory-fields">
                        @for ($index = 0; $index < 5; $index++)
                            @php($phone = old("additional_phones.$index", $customer->profile['additional_phones'][$index] ?? null))
                            <label>Additional phone {{ $index + 1 }}
                                <input name="additional_phones[]" type="tel" maxlength="40" value="{{ is_string($phone) ? $phone : '' }}">
                            </label>
                        @endfor
                    </div>
                </details>
                <fieldset class="inventory-component-list">
                    <legend>Image and attachments</legend>
                    @include('admin.customers.files')
                    <div class="inventory-fields">
                        <label>Customer image
                            <input type="file" name="image" accept="image/jpeg,image/png,image/webp">
                        </label>
                        <label>Attachments (up to five per customer)
                            <input type="file" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.txt,.docx,.xlsx">
                        </label>
                    </div>
                </fieldset>
            </div>
            <div class="inventory-inline">
                <button type="submit">Save customer</button>
                <a href="{{ $customer->exists ? route('admin.customers.customers.show', $customer) : route('admin.customers.customers') }}" data-record-edit-cancel>Cancel</a>
                @if ($customer->exists && request()->header('X-Admin-Fragment') === 'edit-form')
                    <a href="{{ route('admin.customers.customers.show', $customer) }}">View profile</a>
                @endif
            </div>
        </form>
    </section>
@endsection
