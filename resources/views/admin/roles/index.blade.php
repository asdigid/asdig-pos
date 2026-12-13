@extends('admin.page')

@section('workspace')
    @include('admin.feedback', ['statusKey' => 'operation_status'])
    <section class="inventory-panel">
        <nav class="inventory-inline appearance-tabs" aria-label="Built-in roles">
            @foreach ($roles as $key => $label)
                <a href="{{ route('admin.roles', ['role' => $key]) }}" @if ($key === $role) aria-current="page" @endif>
                    {{ $label }}
                </a>
            @endforeach
        </nav>
        <h2>{{ $roles[$role] }}</h2>
        @if ($role === 'admin')
            <p>Administrator access includes role setup, employees, permission requests, and store settings.</p>
            @include('admin.roles.matrix', ['lockedPermissions' => true, 'ownerPreset' => true])
        @else
            <p>View grants access to the module. Clearing it removes the other permissions for that module. Delete includes voiding, archiving, or cancelling where the module supports it.</p>
            <form method="post" action="{{ route('admin.roles.permissions', $role) }}" data-role-setup-form data-saved-permissions="{{ json_encode($permissions, JSON_THROW_ON_ERROR) }}">
                @csrf
                @method('PUT')
                @include('admin.roles.matrix', ['permissions' => old('_token') ? (array) old('permissions', []) : $permissions])
                <div class="inventory-inline role-save-bar">
                    <span role="status" data-role-save-status></span>
                    <button type="button" class="inventory-secondary" data-role-discard hidden>Discard changes</button>
                    <button type="submit">Save permissions</button>
                </div>
            </form>
        @endif
    </section>
    <section class="inventory-panel">
        <div class="inventory-toolbar">
            <h2>Custom roles</h2>
            <a class="inventory-button" href="{{ route('admin.roles.create') }}">Add custom role</a>
        </div>
        @forelse ($customRoles as $customRole)
            <p><a href="{{ route('admin.roles.edit', $customRole) }}">{{ $customRole->title }}</a> · {{ \Illuminate\Support\Str::headline($customRole->status) }}
                <a href="{{ route('admin.roles.show', $customRole) }}">Details</a></p>
        @empty
            <p>No custom roles yet.</p>
        @endforelse
        {{ $customRoles->links() }}
    </section>
@endsection
