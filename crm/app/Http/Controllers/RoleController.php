<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function index(): View
    {
        $this->authorize('roles.view');

        $roles = Role::withCount(['users', 'permissions'])->orderByDesc('is_system')->orderBy('name')->get();

        return view('roles.index', compact('roles'));
    }

    public function create(): View
    {
        $this->authorize('roles.create');

        return view('roles.form', $this->matrixData() + [
            'role' => new Role(['is_active' => true]),
            'granted' => [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('roles.create');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:191', 'unique:roles,name'],
            'description' => ['nullable', 'string', 'max:500'],
            'permissions' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $role = Role::create([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']),
            'description' => $data['description'] ?? null,
            'is_system' => false,
            'is_active' => $request->boolean('is_active'),
        ]);

        $role->permissions()->sync(Permission::whereIn('name', $data['permissions'] ?? [])->pluck('id'));

        return redirect()->route('roles.index')->with('success', "Role \"{$role->name}\" created.");
    }

    public function edit(Role $role): View
    {
        $this->authorize('roles.edit');

        return view('roles.form', $this->matrixData() + [
            'role' => $role,
            'granted' => $role->permissions()->pluck('name')->all(),
        ]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $this->authorize('roles.edit');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:191', "unique:roles,name,{$role->id}"],
            'description' => ['nullable', 'string', 'max:500'],
            'permissions' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        // System roles keep their name and slug so seeded checks stay valid.
        $role->update([
            'name' => $role->is_system ? $role->name : $data['name'],
            'description' => $data['description'] ?? null,
            'is_active' => $role->is_system ? true : $request->boolean('is_active'),
        ]);

        // Admin always has full access (the boxes are locked on screen), so its grants are kept whole, never cleared.
        $role->permissions()->sync($role->slug === Role::ADMIN
            ? Permission::pluck('id')
            : Permission::whereIn('name', $data['permissions'] ?? [])->pluck('id'));

        return redirect()->route('roles.index')->with('success', 'Role permissions updated.');
    }

    public function destroy(Role $role): RedirectResponse
    {
        $this->authorize('roles.delete');

        if ($role->is_system) {
            return back()->with('error', 'Baseline roles cannot be deleted.');
        }

        if ($role->users()->exists()) {
            return back()->with('error', 'Reassign this role\'s users before deleting it.');
        }

        $role->delete();

        return redirect()->route('roles.index')->with('success', 'Role deleted.');
    }

    private function matrixData(): array
    {
        $modules = PermissionRegistry::modules();
        $grouped = [];

        foreach ($modules as $key => $meta) {
            $grouped[$meta['group']][$key] = $meta;
        }

        return [
            'moduleGroups' => $grouped,
            'actionLabels' => [
                PermissionRegistry::VIEW => 'View',
                PermissionRegistry::CREATE => 'Create',
                PermissionRegistry::EDIT => 'Edit',
                PermissionRegistry::DELETE => 'Delete',
                PermissionRegistry::FINALISE => 'Finalise',
                PermissionRegistry::CLOSE => 'Close',
                PermissionRegistry::APPROVE => 'Approve',
                PermissionRegistry::EXPORT => 'Export',
            ],
        ];
    }
}
