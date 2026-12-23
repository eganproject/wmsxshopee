<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Support\Marketplace\SyncLogs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Riwayat sinkron per toko dan push yang masuk dari Shopee / TikTok, plus
 * tombol kirim ulang stok yang gagal dan proses ulang push yang gagal.
 * Logika ada di App\Support\Marketplace\SyncLogs (dipakai juga oleh API Next.js).
 */
class MarketplaceSyncLogController extends Controller
{
    public const STATUSES = ['success' => 'Berhasil', 'failed' => 'Gagal'];

    public const PUSH_STATUSES = [
        'pending' => 'Menunggu',
        'retrying' => 'Diulang',
        'processed' => 'Diproses',
        'ignored' => 'Diabaikan',
        'failed' => 'Gagal',
    ];

    public function index(Request $request): View
    {
        return view('marketplace.sync-logs', (new SyncLogs($request))->viewData());
    }

    /** Kirim ulang semua stok ke toko yang punya SKU gagal kirim (dan boleh disinkron user ini). */
    public function retryStock(Request $request): RedirectResponse
    {
        [$type, $message] = SyncLogs::retryStock($request);

        return back()->with($type, $message);
    }

    /** Proses ulang push yang gagal (dalam 7 hari terakhir). */
    public function retryPush(Request $request): RedirectResponse
    {
        [$type, $message] = SyncLogs::retryPush($request);

        return back()->with($type, $message);
    }

    /** Ulangi satu job gagal, atau semua bila tanpa id. */
    public function retryJob(Request $request, ?string $job = null): RedirectResponse
    {
        [$type, $message] = SyncLogs::retryJob($request, $job);

        return back()->with($type, $message);
    }

    /** Hapus satu job gagal dari daftar, atau semua bila tanpa id. */
    public function forgetJob(Request $request, ?string $job = null): RedirectResponse
    {
        [$type, $message] = SyncLogs::forgetJob($request, $job);

        return back()->with($type, $message);
    }
}
