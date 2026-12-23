<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Admin\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.roles.index', (new Roles($request))->viewData());
    }

    public function create(Request $request): View
    {
        return view('admin.roles.create', (new Roles($request))->formData(new Role));
    }

    public function store(Request $request): RedirectResponse
    {
        [$type, $message] = (new Roles($request))->store();

        return redirect()->route('admin.roles.index')->with($type, $message);
    }

    public function edit(Request $request, Role $role): View|RedirectResponse
    {
        if (Roles::isSuperAdminRole($role)) {
            return redirect()->route('admin.roles.index')
                ->with('info', 'Role Super Admin otomatis memiliki semua akses dan tidak bisa diubah.');
        }

        $roles = new Roles($request);
        $roles->ensureCanManage($role);

        return view('admin.roles.edit', $roles->formData($role));
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        [$type, $message] = (new Roles($request))->update($role);

        return redirect()->route('admin.roles.index')->with($type, $message);
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        [$type, $message, $redirect] = (new Roles($request))->destroy($role);

        return $redirect ? redirect()->route('admin.roles.index')->with($type, $message) : back()->with($type, $message);
    }
}
