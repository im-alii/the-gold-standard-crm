<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class PermissionController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:permissions.view', only: ['index']),
            new Middleware('permission:permissions.create', only: ['create', 'store']),
            new Middleware('permission:permissions.edit', only: ['edit', 'update']),
            new Middleware('permission:permissions.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        $permissions = Permission::query()
            ->select(['id', 'name'])
            ->with('roles:id,name')
            ->when($request->filled('search'), function ($query) use ($request): void {
                $query->where('name', 'like', '%'.$request->input('search').'%');
            })
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        $grouped = $permissions->getCollection()
            ->groupBy(fn (Permission $permission): string => Str::before($permission->name, '.'))
            ->sortKeys();

        return view('admin.roles-permissions.permissions.index', [
            'permissions' => $permissions,
            'grouped' => $grouped,
            'corePermissions' => RoleSeeder::CORE_PERMISSIONS,
        ]);
    }

    public function create(): View
    {
        return view('admin.roles-permissions.permissions.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:permissions,name', 'regex:/^[a-z0-9]+(\.[a-z0-9]+)+$/'],
        ], [
            'name.regex' => 'The permission name must be lowercase, dotted, e.g. policies.view.team.',
        ]);

        Permission::create(['name' => $validated['name'], 'guard_name' => 'web']);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        return redirect()->route('admin.permissions.index')
            ->with('success', "Permission '{$validated['name']}' created.");
    }

    public function edit(Permission $permission): View
    {
        return view('admin.roles-permissions.permissions.edit', [
            'permission' => $permission,
            'isCore' => in_array($permission->name, RoleSeeder::CORE_PERMISSIONS, true),
        ]);
    }

    public function update(Request $request, Permission $permission): RedirectResponse
    {
        if (in_array($permission->name, RoleSeeder::CORE_PERMISSIONS, true)) {
            return redirect()->route('admin.permissions.index')
                ->with('error', "Core permission '{$permission->name}' cannot be renamed.");
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:permissions,name,'.$permission->id, 'regex:/^[a-z0-9]+(\.[a-z0-9]+)+$/'],
        ], [
            'name.regex' => 'The permission name must be lowercase, dotted, e.g. policies.view.team.',
        ]);

        $permission->update(['name' => $validated['name']]);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        return redirect()->route('admin.permissions.index')
            ->with('success', "Permission '{$permission->name}' updated.");
    }

    public function destroy(Permission $permission): RedirectResponse
    {
        if (in_array($permission->name, RoleSeeder::CORE_PERMISSIONS, true)) {
            return redirect()->route('admin.permissions.index')
                ->with('error', "Core permission '{$permission->name}' cannot be deleted.");
        }

        $permission->roles()->detach();
        $permission->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        return redirect()->route('admin.permissions.index')
            ->with('success', "Permission '{$permission->name}' deleted.");
    }
}
