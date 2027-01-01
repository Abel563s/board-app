<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RolePermissionController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/roles-permissions', [
            'roles' => Role::with('permissions')->orderBy('name')->get(),
            'permissions' => Permission::orderBy('key')->get(['id', 'key', 'name']),
        ]);
    }

    public function update(Request $request, Role $role, ActivityLogger $logger): RedirectResponse
    {
        $data = $request->validate([
            'permission_ids' => ['present', 'array'],
            'permission_ids.*' => ['integer', 'distinct', Rule::exists('permissions', 'id')],
        ]);

        $before = $role->permissions()->orderBy('permissions.key')->pluck('permissions.key')->all();
        $role->permissions()->sync($data['permission_ids']);
        $after = $role->permissions()->orderBy('permissions.key')->pluck('permissions.key')->all();
        $logger->log($request, 'role.permissions_updated', $role, ['permissions' => $before], ['permissions' => $after]);

        return back()->with('success', 'Role permissions updated.');
    }
}
