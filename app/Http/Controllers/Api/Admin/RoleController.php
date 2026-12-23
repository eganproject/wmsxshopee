<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Support\Admin\Roles;
use App\Support\Frontend;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

/** Role & Permission untuk frontend Next.js. */
class RoleController extends Controller
{
    use RespondsForNext;

    public function index(Request $request): JsonResponse
    {
        return response()->json((new Roles($request))->api());
    }

    public function form(Request $request, ?Role $role = null): JsonResponse
    {
        $roles = new Roles($request);

        if ($role) {
            // Super Admin otomatis punya semua akses: halaman Next mengarahkan kembali ke daftar.
            if (Roles::isSuperAdminRole($role)) {
                return response()->json(['locked' => true, 'redirect' => Frontend::url('admin.roles.index')]);
            }

            $roles->ensureCanManage($role);
        }

        return response()->json($roles->formApi($role ?? new Role));
    }

    public function store(Request $request): JsonResponse
    {
        [$type, $message, $redirect] = (new Roles($request))->store();

        return $this->result($message, $type, $redirect);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        [$type, $message, $redirect] = (new Roles($request))->update($role);

        return $this->result($message, $type, $redirect);
    }

    public function destroy(Request $request, Role $role): JsonResponse
    {
        [$type, $message] = (new Roles($request))->destroy($role);

        return $this->result($message, $type);
    }
}
