<div class="admin-header-actions">
    @php
        $quickActions = [
            'admin.work-orders.create' => 'New work order',
            'admin.receiving.create' => 'Receive stock',
            'admin.customers.customers.create' => 'New customer',
            'admin.inventory.items.create' => 'New item',
            'admin.appointments.create' => 'New appointment',
        ];
        $quickActions = array_filter($quickActions, $canOpen, ARRAY_FILTER_USE_KEY);
        $canSell = $adminUser->hasModulePermission('register', 'add');
    @endphp
    @if ($canSell || $quickActions)
        <details class="admin-header-menu" name="admin-header-menu">
            <summary class="admin-header-control"><span aria-hidden="true">+</span> Add</summary>
            <div class="admin-header-popover" aria-label="Quick add">
                @if ($canSell)<a href="{{ route('register.index') }}">New sale</a>@endif
                @foreach ($quickActions as $route => $label)
                    <a href="{{ route($route) }}">{{ $label }}</a>
                @endforeach
            </div>
        </details>
    @endif

    <a class="admin-header-control admin-register-link" href="{{ route('register.index') }}">
        <x-admin-icon name="sales" />
        <span>Open register</span>
    </a>

    <details class="admin-header-menu" name="admin-header-menu">
        <summary class="admin-header-control admin-account-toggle" aria-label="Account menu for {{ auth()->user()->name }}">
            <span class="admin-account-avatar" aria-hidden="true">{{ Illuminate\Support\Str::upper(Illuminate\Support\Str::substr(auth()->user()->name, 0, 1)) }}</span>
            <span class="admin-account-name">{{ auth()->user()->name }}</span>
        </summary>
        <div class="admin-header-popover" aria-label="Account shortcuts">
            @if ($canOpen('support'))
            <a href="{{ route('admin.support') }}"><x-admin-icon name="support" /> Support</a>
            @endif
            @if ($canOpen('store-config'))
            <a href="{{ route('admin.store-config') }}"><x-admin-icon name="store-config" /> Store settings</a>
            @endif
            @if ($canOpen('receipt-template'))
            <a href="{{ route('admin.receipt-template') }}"><x-admin-icon name="receipt-template" /> Receipt design</a>
            @endif
            @if ($canOpen('messages'))
            <a href="{{ route('admin.messages') }}"><x-admin-icon name="messages" /> Messages</a>
            @endif
            <form action="{{ route('logout') }}" method="post" data-admin-signout>
                @csrf
                <button type="submit" class="admin-header-logout"><x-admin-icon name="logout" /> Sign out</button>
            </form>
        </div>
    </details>
</div>
