<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Admin\Users;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Manajemen User untuk frontend Next.js. */
class UserController extends Controller
{
    use RespondsForNext;

    public function index(Request $request): JsonResponse
    {
        return response()->json((new Users($request))->api());
    }

    public function form(Request $request, ?User $user = null): JsonResponse
    {
        $users = new Users($request);

        if ($user) {
            $users->ensureCanManage($user);
        }

        return response()->json($users->formApi($user ?? new User(['is_active' => true])));
    }

    public function store(Request $request): JsonResponse
    {
        [$type, $message, $redirect] = (new Users($request))->store();

        return $this->result($message, $type, $redirect);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        [$type, $message, $redirect] = (new Users($request))->update($user);

        return $this->result($message, $type, $redirect);
    }

    public function status(Request $request, User $user): JsonResponse
    {
        [$type, $message] = (new Users($request))->toggleStatus($user);

        return $this->result($message, $type);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        [$type, $message] = (new Users($request))->destroy($user);

        return $this->result($message, $type);
    }
}
