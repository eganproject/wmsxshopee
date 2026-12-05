<?php

namespace App\Jobs;

use App\Models\MarketplaceSyncLog;
use App\Models\ShopeeProductCopy;
use App\Services\Shopee\ShopeeException;
use App\Services\Shopee\ShopeeProductCopier;
use App\Support\BackgroundTasks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Salin produk antar toko Shopee di antrean: tiap produk butuh beberapa panggilan
 * API (gambar diunggah ulang), jadi tidak mungkin selesai dalam satu request web.
 * Kemajuan dicatat per produk di ShopeeProductCopyItem dan dipantau halaman batch.
 */
class CopyShopeeProducts implements ShouldQueue
{
    use Queueable;

    /** Tidak diulang otomatis: produk yang gagal bisa disalin ulang dari halaman. */
    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public readonly int $copyId, public readonly int $userId) {}

    /** Masukkan ke antrean dan catat sebagai tugas latar user. */
    public static function start(ShopeeProductCopy $copy, int $userId): void
    {
        BackgroundTasks::start($userId, $copy->taskKey(), "Salin {$copy->total} produk Shopee ke ".$copy->targetShop->displayName());

        static::dispatch($copy->id, $userId);
    }

    public function handle(ShopeeProductCopier $copier): void
    {
        $copy = ShopeeProductCopy::find($this->copyId);

        if (! $copy) {
            BackgroundTasks::finish($this->userId, "copy:shopee:{$this->copyId}", false, 'batch salin produk sudah dihapus.');

            return;
        }

        try {
            $copy = MarketplaceSyncLog::as('manual', fn () => $copier->run($copy));
        } catch (ShopeeException $e) {
            $copy->update(['status' => 'done', 'finished_at' => now()]);
            BackgroundTasks::finish($this->userId, $copy->taskKey(), false, 'Salin produk GAGAL, '.$e->getMessage());

            return;
        }

        $message = "Salin produk selesai: {$copy->succeeded} berhasil".($copy->failed ? ", {$copy->failed} gagal" : '').'.';
        BackgroundTasks::finish($this->userId, $copy->taskKey(), $copy->failed === 0, $message);
    }

    public function failed(?Throwable $e): void
    {
        ShopeeProductCopy::whereKey($this->copyId)->update(['status' => 'done', 'finished_at' => now()]);
        ShopeeProductCopy::find($this->copyId)?->items()->whereIn('status', ['pending', 'running'])->update(['status' => 'failed', 'message' => 'Proses berhenti di tengah jalan: '.($e?->getMessage() ?? 'worker antrean berhenti').'. Salin ulang produk ini.']);
        BackgroundTasks::finish($this->userId, "copy:shopee:{$this->copyId}", false, 'Salin produk GAGAL, proses berhenti di tengah jalan. Buka halaman batch untuk detailnya.');
    }
}
