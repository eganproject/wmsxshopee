<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Support\Notifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Notifikasi untuk frontend Next.js: lonceng (ringkasan) dan halaman lengkap. */
class NotificationController extends Controller
{
    use RespondsForNext;

    public function index(Request $request, Notifications $notifications): JsonResponse
    {
        return response()->json($notifications->page($request->user()));
    }

    public function summary(Request $request, Notifications $notifications): JsonResponse
    {
        return response()->json($notifications->summary($request->user()))->header('Cache-Control', 'no-store');
    }

    public function read(Request $request, Notifications $notifications): JsonResponse
    {
        [$type, $message] = $notifications->read($request, $request->user());

        return $this->result($message, $type);
    }
}
