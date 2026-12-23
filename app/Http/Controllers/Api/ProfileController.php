<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Support\Profile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Profil Saya untuk frontend Next.js. */
class ProfileController extends Controller
{
    use RespondsForNext;

    public function show(Request $request): JsonResponse
    {
        return response()->json((new Profile($request))->api());
    }

    public function update(Request $request): JsonResponse
    {
        [$type, $message] = (new Profile($request))->update();

        return $this->result($message, $type);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        [$type, $message] = (new Profile($request))->updatePassword();

        return $this->result($message, $type);
    }
}
