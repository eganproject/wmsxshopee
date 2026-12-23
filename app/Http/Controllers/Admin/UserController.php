<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Admin\Users;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.users.index', (new Users($request))->viewData());
    }

    public function create(Request $request): View
    {
        return view('admin.users.create', (new Users($request))->formData(new User(['is_active' => true])));
    }

    public function store(Request $request): RedirectResponse
    {
        [$type, $message] = (new Users($request))->store();

        return redirect()->route('admin.users.index')->with($type, $message);
    }

    public function edit(Request $request, User $user): View
    {
        $users = new Users($request);
        $users->ensureCanManage($user);

        return view('admin.users.edit', $users->formData($user));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        [$type, $message] = (new Users($request))->update($user);

        return redirect()->route('admin.users.index')->with($type, $message);
    }

    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        [$type, $message] = (new Users($request))->toggleStatus($user);

        return back()->with($type, $message);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        [$type, $message] = (new Users($request))->destroy($user);

        return redirect()->route('admin.users.index')->with($type, $message);
    }
}
