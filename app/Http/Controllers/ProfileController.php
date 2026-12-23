<?php

namespace App\Http\Controllers;

use App\Support\Profile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        [$type, $message] = (new Profile($request))->update();

        return back()->with($type, $message);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        [$type, $message] = (new Profile($request))->updatePassword();

        return back()->with($type, $message);
    }
}
