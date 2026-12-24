<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $s = trim((string) $request->query('q'));
        $rows = User::with(['roles', 'employee'])->when($s, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('username', 'like', "%$s%")->orWhere('email', 'like', "%$s%")))
            ->when($request->query('role'), fn ($q, $r) => $q->whereHas('roles', fn ($w) => $w->where('name', $r)))->orderBy('name')->paginate(20)->withQueryString();

        return view('users.index', ['rows' => $rows, 'roles' => Role::orderBy('id')->get()]);
    }

    public function create()
    {
        return view('users.form', ['u' => new User(['is_active' => true]), 'roles' => Role::orderBy('id')->get()]);
    }

    public function store(Request $request)
    {
        $d = $this->validated($request);
        DB::transaction(function () use ($d) {
            $u = User::create(collect($d)->except(['roles', 'employee_id'])->all() + ['must_change_password' => true]);
            $this->link($u, $d);
        });

        return redirect()->route('users.index')->with('success', 'Pengguna ditambahkan. Kata sandi wajib diganti saat pertama masuk.');
    }

    public function edit(User $user)
    {
        return view('users.form', ['u' => $user->load('roles', 'employee'), 'roles' => Role::orderBy('id')->get()]);
    }

    public function update(Request $request, User $user)
    {
        $d = $this->validated($request, $user);
        if ($user->hasRole('super-admin') && (! in_array('super-admin', $d['roles'], true) || ! $d['is_active']) && User::role('super-admin')->where('is_active', true)->count() <= 1) {
            return back()->with('error', 'Harus tersisa minimal satu Super Admin yang aktif.');
        }
        DB::transaction(function () use ($user, $d) {
            $attrs = collect($d)->except(['roles', 'employee_id'])->filter(fn ($v, $k) => $k !== 'password' || filled($v))->all();
            $user->update($attrs + (isset($attrs['password']) ? ['must_change_password' => true] : []));
            $this->link($user, $d);
        });

        return redirect()->route('users.index')->with('success', 'Pengguna diperbarui.');
    }

    public function destroy(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 422, 'Anda tidak dapat menghapus akun sendiri.');
        if ($user->hasRole('super-admin') && User::role('super-admin')->where('is_active', true)->count() <= 1) {
            return back()->with('error', 'Harus tersisa minimal satu Super Admin yang aktif.');
        }
        $user->employee?->update(['user_id' => null]);
        $user->tokens()->delete();
        $user->delete();

        return back()->with('success', 'Akun dihapus.');
    }

    private function link(User $u, array $d): void
    {
        $before = $u->getRoleNames()->all();
        $u->syncRoles($d['roles']);
        if ($before !== $d['roles']) {
            AuditLogger::log('user.role_changed', $u, ['roles' => $before], ['roles' => $d['roles']]);
        }
        $current = $u->employee()->first();
        if ((int) $current?->id !== (int) ($d['employee_id'] ?? 0)) {
            $current?->update(['user_id' => null]);
            Employee::whereKey($d['employee_id'] ?? 0)->first()?->update(['user_id' => $u->id]);
        }
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $request->merge(['is_active' => $request->boolean('is_active')]);

        return $request->validate([
            'name' => 'required|string|max:255', 'username' => ['required', 'alpha_dash', 'max:60', Rule::unique('users')->ignore($user?->id)], 'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user?->id)],
            'password' => [$user ? 'nullable' : 'required', Password::min(10)->letters()->numbers()], 'is_active' => 'boolean', 'roles' => 'required|array|min:1', 'roles.*' => Rule::exists('roles', 'name'),
            'employee_id' => ['nullable', Rule::exists('employees', 'id')->withoutTrashed()->where(fn ($q) => $q->where(fn ($w) => $w->whereNull('user_id')->when($user, fn ($x) => $x->orWhere('user_id', $user->id))))],
        ], ['employee_id.exists' => 'Pegawai ini sudah terhubung dengan akun lain.']);
    }
}
