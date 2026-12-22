<?php

use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\MeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API untuk frontend Next.js (frontend/)
|--------------------------------------------------------------------------
|
| Dipanggil dari domain yang sama memakai cookie sesi login (Sanctum mode SPA,
| lihat statefulApi di bootstrap/app.php), jadi tidak ada token yang disimpan
| di browser. Setiap route tetap dijaga permission lewat middleware can:,
| sama seperti route web; PermissionCoverageTest ikut memeriksa route di sini.
|
*/

Route::middleware(['auth:sanctum', 'active'])->name('api.')->group(function () {
    Route::get('me', MeController::class)->name('me');

    // Dipanggil browser dari halaman Next.js supaya masa berlaku cookie sesi ikut diperpanjang
    // (respons /api/* yang dipanggil server Next.js tidak sampai ke browser).
    Route::get('session', fn () => response()->json(['ok' => true]))->name('session');

    // Dashboard terbuka untuk semua user login; tiap panel dicek dashboard.view + hak modulnya di DashboardData.
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});
