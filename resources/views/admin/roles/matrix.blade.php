<div class="inventory-table-wrap role-permission-table" data-role-permissions>
    <table class="inventory-table" aria-label="Module permissions">
        <colgroup>
            <col class="role-module-column">
            <col class="role-action-column" span="4">
        </colgroup>
        <thead>
            <tr>
                <th scope="col">Module</th>
                @foreach (\App\Auth\RolePermissions::ACTIONS as $label)
                    <th scope="col">{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        @foreach (\App\Auth\RolePermissions::groups() as $group => $modules)
        <tbody>
            <tr class="role-permission-group"><th scope="rowgroup" colspan="5">{{ $group }}</th></tr>
            @foreach ($modules as $moduleKey => [$moduleLabel, $available])
                <tr data-role-module>
                    <th scope="row">
                        {{ $moduleLabel }}
                        @if ($functions = (\App\Auth\RolePermissions::moduleActions()[$moduleKey] ?? []))
                            <div class="role-module-functions" role="group" aria-label="{{ $moduleLabel }} functions">
                                @foreach ($functions as $function => [$functionLabel, $required])
                                    <label>
                                        <input type="checkbox" name="permissions[{{ $moduleKey }}][]" value="{{ $function }}"
                                            aria-label="{{ $moduleLabel }} {{ $functionLabel }}" data-role-requires="{{ $required }}"
                                            @checked(in_array($function, $permissions[$moduleKey] ?? [], true))
                                            @disabled($lockedPermissions ?? false)>
                                        {{ $functionLabel }}
                                    </label>
                                @endforeach
                                @if ($moduleKey === 'permission-requests')
                                    <label>
                                        <input type="checkbox" aria-label="Approve permission requests" title="Reserved for Owner (Admin)"
                                            @checked($ownerPreset ?? false) disabled>
                                        Approve and grant admin access
                                    </label>
                                @endif
                            </div>
                        @endif
                    </th>
                    @foreach (\App\Auth\RolePermissions::ACTIONS as $action => $label)
                        <td>
                            @if (in_array($action, $available, true))
                                @php
                                    $actionLabel = \App\Auth\RolePermissions::actionLabel($moduleKey, $action);
                                    $helpId = "role-help-$moduleKey-$action";
                                @endphp
                                <div class="role-action-control">
                                    <input type="checkbox" name="permissions[{{ $moduleKey }}][]" value="{{ $action }}"
                                        aria-label="{{ $moduleLabel }} {{ $label }}"
                                        @checked(in_array($action, $permissions[$moduleKey] ?? [], true))
                                        @disabled($lockedPermissions ?? false)>
                                    @if ($actionLabel !== $label)
                                        <button type="button" class="inventory-secondary role-action-info" popovertarget="{{ $helpId }}"
                                            aria-label="About {{ $moduleLabel }} {{ $label }}" data-role-action-info>ⓘ</button>
                                        <div id="{{ $helpId }}" class="role-action-help" popover>{{ $actionLabel }}</div>
                                    @endif
                                </div>
                            @else
                                <span aria-label="Unavailable">—</span>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
        @endforeach
        <tbody>
            <tr class="role-permission-group"><th scope="rowgroup" colspan="5">Administrator only</th></tr>
            @foreach ([
                'Dashboard' => ['view'],
                'Employees' => ['add', 'view', 'edit'],
                'Role setup' => ['add', 'view', 'edit'],
                'Team messages' => ['add', 'view', 'delete'],
                'Locations' => ['add', 'view', 'edit', 'delete'],
                'Store settings, Themes, and Receipt' => ['view', 'edit'],
            ] as $ownerModule => $available)
                <tr>
                    <th scope="row">{{ $ownerModule }}</th>
                    @foreach (\App\Auth\RolePermissions::ACTIONS as $action => $label)
                        <td>
                            @if (in_array($action, $available, true))
                                <input type="checkbox" aria-label="{{ $ownerModule }} {{ $label }}"
                                    title="Reserved for administrators" @checked($ownerPreset ?? false) disabled>
                            @else
                                <span aria-label="Unavailable">—</span>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
