<?php

namespace App\Http\Controllers;

use App\Services\AlertService;
use App\Support\Notifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Halaman Notifikasi: semua peringatan yang boleh dilihat user, dengan contoh baris per grup. */
class NotificationController extends Controller
{
    public function index(Request $request, AlertService $alerts): View
    {
        $user = $request->user();

        // Halaman ini selalu menghitung ulang, jadi lonceng ikut disegarkan.
        AlertService::forget($user);

        return view('notifications.index', [
            'groups' => $alerts->groups($user, 10),
        ]);
    }

    /**
     * Tandai dibaca: satu baris (group + item), satu grup (group), atau semuanya.
     * Peringatannya tetap tampil selama masalahnya ada, hanya tidak dihitung baru lagi.
     */
    public function read(Request $request, Notifications $notifications): RedirectResponse
    {
        [$type, $message] = $notifications->read($request, $request->user());

        return back()->with($type, $message);
    }
}
