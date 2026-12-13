<?php

namespace App\Http\Controllers;

use App\Auth\RolePermissions;
use App\Models\PosRecord;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RoleSetupController extends Controller
{
    public function index(Request $request): View
    {
        $role = $request->validate(['role' => 'nullable|in:staff,supervisor,manager,admin'])['role'] ?? 'staff';

        return view('admin.roles.index', [
            'title' => 'Role setup', 'sectionTitle' => 'Team',
            'description' => 'Set module access for Staff, Supervisor, Manager, and custom employee roles.',
            'role' => $role, 'roles' => User::ACCESS_ROLES,
            'permissions' => RolePermissions::preset($role),
            'customRoles' => PosRecord::where('kind', 'roles')->orderBy('title')->simplePaginate(20)->withQueryString(),
        ]);
    }

    public function update(Request $request, string $role): RedirectResponse
    {
        $data = $request->validate(['permissions' => 'sometimes|array']);
        $permissions = RolePermissions::validate($data['permissions'] ?? []);

        DB::table('pos_settings')->upsert([
            ['key' => "role-permissions-$role", 'value' => json_encode($permissions, JSON_THROW_ON_ERROR)],
        ], ['key'], ['value']);

        return to_route('admin.roles', ['role' => $role])->with('operation_status', 'Role permissions saved.');
    }
}
