@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'integration_status'])

    @if ($secret)
        <section class="inventory-panel inventory-form-panel">
            <h2>New API key</h2>
            <p>Copy this key now. It is shown once.</p>
            <label>API key <input type="text" value="{{ $secret }}" readonly autocomplete="off"></label>
        </section>
    @endif

    <section class="inventory-panel inventory-form-panel">
        <h2>Catalog and stock API keys</h2>
        <form method="post" action="{{ route('admin.integrations.issue') }}" class="inventory-inline">
            @csrf
            <label>Connection name <input type="text" name="label" value="{{ old('label') }}" maxlength="80" required></label>
            <button type="submit">Create API key</button>
        </form>
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr><th scope="col">Connection</th><th scope="col">Created</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                    @forelse ($keys as $key)
                        <tr>
                            <th scope="row">{{ $key['label'] }}</th><td>{{ $key['created_at'] }}</td>
                            <td>
                                <details>
                                    <summary>Revoke</summary>
                                    <form method="post" action="{{ route('admin.integrations.revoke', $key['id']) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inventory-danger">Revoke key for {{ $key['label'] }}</button>
                                    </form>
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3">No API keys created.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="inventory-panel inventory-form-panel">
        <h2>Connection details</h2>
        <p>Send the API key in the <code>Authorization: Bearer &lt;API key&gt;</code> header. All endpoints use GET.</p>
        <dl class="inventory-fields customer-details">
            <div><dt>Products and kits</dt><dd><code>{{ route('integration.products') }}</code></dd></div>
            <div><dt>Active outlets</dt><dd><code>{{ route('integration.outlets') }}</code></dd></div>
            <div><dt>Stock by outlet</dt><dd><code>{{ route('integration.outlets') }}/&lt;outlet ID&gt;/stock</code></dd></div>
        </dl>
        <p>Product prices include applicable public promotions. Outlet stock lists on-hand quantities for individual items. For products and stock, send <code>next_after_id</code> back as <code>after_id</code> to fetch the next page.</p>
    </section>
@endsection
