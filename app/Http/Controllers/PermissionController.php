<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Support\PermissionRegistry;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PermissionController extends Controller
{
    public function index()
    {
        $this->authorize('manage_permissions');

        $permissions = Permission::orderBy('module')->orderBy('slug')->get();

        return Inertia::render('Permissions/Index', [
            'permissions' => $permissions,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('manage_permissions');

        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:permissions',
            'slug' => 'required|string|max:255|unique:permissions',
            'module' => 'required|string|max:100',
            'description' => 'nullable|string',
        ]);

        $permission = Permission::create($validated);

        logActivity('create', "Created permission: {$permission->name}", Permission::class, $permission->id);

        return back()->with('success', 'Permission created successfully');
    }

    public function update(Request $request, Permission $permission)
    {
        $this->authorize('manage_permissions');

        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:permissions,name,' . $permission->id,
            'slug' => 'required|string|max:255|unique:permissions,slug,' . $permission->id,
            'module' => 'required|string|max:100',
            'description' => 'nullable|string',
        ]);

        $permission->update($validated);

        logActivity('update', "Updated permission: {$permission->name}", Permission::class, $permission->id);

        return back()->with('success', 'Permission updated successfully');
    }

    public function destroy(Permission $permission)
    {
        $this->authorize('manage_permissions');

        if ($permission->roles()->count() > 0) {
            return back()->with('error', 'Cannot delete permission assigned to roles');
        }

        $permissionName = $permission->name;
        $permission->delete();

        logActivity('delete', "Deleted permission: {$permissionName}", Permission::class, $permission->id);

        return back()->with('success', 'Permission deleted successfully');
    }

    public function sync()
    {
        $this->authorize('manage_permissions');

        $count = PermissionRegistry::sync();

        logActivity('create', "Synced {$count} system permissions", Permission::class);

        return back()->with('success', "Synced {$count} system permissions successfully");
    }
}
