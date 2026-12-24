<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index()
    {
        return view('roles.index', ['rows' => Role::withCount(['users', 'permissions'])->orderBy('id')->get()]);
    }

    public function create()
    {
        return view('roles.form', ['role' => new Role, 'owned' => []]);
    }

    public function store(Request $request)
    {
        $d = $this->validated($request);
        $role = Role::create(['name' => Str::slug($d['label']), 'label' => $d['label'], 'description' => $d['description'] ?? null, 'guard_name' => 'web']);
        $role->syncPermissions($d['permissions'] ?? []);
        AuditLogger::log('role.created', $role, [], ['label' => $d['label'], 'permissions' => $d['permissions'] ?? []]);

        return redirect()->route('roles.index')->with('success', 'Peran ditambahkan.');
    }

    public function edit(Role $role)
    {
        return view('roles.form', ['role' => $role, 'owned' => $role->permissions->pluck('name')->all()]);
    }

    public function update(Request $request, Role $role)
    {
        abort_if($role->name === 'super-admin', 422, 'Hak akses Super Admin selalu penuh dan tidak dapat dikurangi.');
        $d = $this->validated($request, $role);
        $before = $role->permissions->pluck('name')->all();
        $role->update(['label' => $d['label'], 'description' => $d['description'] ?? null]);
        $role->syncPermissions($d['permissions'] ?? []);
        AuditLogger::log('role.updated', $role, ['permissions' => $before], ['permissions' => $d['permissions'] ?? []]);

        return redirect()->route('roles.index')->with('success', 'Peran diperbarui.');
    }

    public function destroy(Role $role)
    {
        if ($role->is_system || $role->users()->exists()) {
            return back()->with('error', $role->is_system ? 'Peran bawaan tidak dapat dihapus.' : 'Peran masih dipakai pengguna.');
        }
        AuditLogger::log('role.deleted', $role, ['name' => $role->name]);
        $role->delete();

        return back()->with('success', 'Peran dihapus.');
    }

    private function validated(Request $request, ?Role $role = null): array
    {
        $d = $request->validate(['label' => ['required', 'string', 'max:60', Rule::unique('roles', 'label')->ignore($role?->id)], 'description' => 'nullable|string|max:255', 'permissions' => 'nullable|array', 'permissions.*' => Rule::exists('permissions', 'name')]);
        if (! $role && Role::where('name', Str::slug($d['label']))->exists()) {
            throw ValidationException::withMessages(['label' => 'Nama peran ini sudah dipakai.']);
        }

        return $d;
    }
}
