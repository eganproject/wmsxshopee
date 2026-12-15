<?php

namespace App\Services;

use App\Jobs\PrepareShippingLabels;
use App\Models\SalesOrder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Simpanan label resi marketplace yang disiapkan di latar belakang.
 *
 * Begitu pengiriman diatur, job PrepareShippingLabels mengambil PDF label dari
 * Shopee/TikTok dan menyimpannya di disk lokal. Cetak Resi lalu tinggal membaca
 * file itu: ratusan resi tercetak dalam hitungan detik, tanpa menunggu Shopee.
 * Pesanan yang labelnya belum tersimpan tetap diambil langsung seperti biasa.
 */
class ShippingLabelCache
{
    public const DISK = 'local';

    /** Pesanan per job penyiapan (satu toko). */
    public const BATCH_SIZE = 10;

    public static function enabled(): bool
    {
        return (bool) config('marketplace.label_prefetch', true);
    }

    /** Simpanan dianggap berlaku hanya bila nomor resinya masih sama dengan saat disimpan. */
    public function valid(SalesOrder $order): bool
    {
        return filled($order->shipping_label_path)
            && (string) $order->shipping_label_cached_for === (string) $order->tracking_number;
    }

    /** Isi PDF label yang tersimpan, atau null bila belum ada / kedaluwarsa / file hilang. */
    public function get(SalesOrder $order): ?string
    {
        if (! self::enabled() || ! $this->valid($order)) {
            return null;
        }

        $pdf = Storage::disk(self::DISK)->get($order->shipping_label_path);

        return is_string($pdf) && str_starts_with($pdf, '%PDF') ? $pdf : null;
    }

    public function put(SalesOrder $order, string $pdf): void
    {
        $path = sprintf('shipping-labels/%s/%d.pdf', now()->format('Y/m'), $order->id);
        Storage::disk(self::DISK)->put($path, $pdf);

        $values = [
            'shipping_label_path' => $path,
            'shipping_label_cached_at' => now(),
            'shipping_label_cached_for' => (string) $order->tracking_number,
        ];
        SalesOrder::withoutGlobalScope('warehouse_access')->whereKey($order->id)->toBase()->update($values);
        $order->forceFill($values)->syncOriginal();
    }

    public function forget(SalesOrder $order): void
    {
        if (filled($order->shipping_label_path)) {
            Storage::disk(self::DISK)->delete($order->shipping_label_path);
        }

        $values = ['shipping_label_path' => null, 'shipping_label_cached_at' => null, 'shipping_label_cached_for' => null];
        SalesOrder::withoutGlobalScope('warehouse_access')->whereKey($order->id)->toBase()->update($values);
        $order->forceFill($values)->syncOriginal();
    }

    /**
     * Antrekan penyiapan label untuk pesanan marketplace yang labelnya sudah bisa dicetak
     * tetapi belum tersimpan. Dikelompokkan per toko, maks. BATCH_SIZE pesanan per job.
     *
     * @param  Collection<int, SalesOrder>  $orders
     * @return int jumlah pesanan yang diantrekan
     */
    public static function queue(Collection $orders): int
    {
        if (! self::enabled()) {
            return 0;
        }

        $cache = new self;
        $eligible = $orders->filter(fn (SalesOrder $order) => $order->isMarketplace() && $order->hasShippingLabel() && ! $cache->valid($order));

        if ($eligible->isEmpty()) {
            return 0;
        }

        $groups = $eligible->groupBy(fn (SalesOrder $order) => $order->isShopee() ? 'shopee:'.$order->shopee_shop_id : 'tiktok:'.$order->tiktok_shop_id);
        foreach ($groups as $group) {
            foreach ($group->chunk(self::BATCH_SIZE) as $chunk) {
                PrepareShippingLabels::dispatch($chunk->pluck('id')->values()->all());
            }
        }

        SalesOrder::withoutGlobalScope('warehouse_access')->whereKey($eligible->pluck('id'))->toBase()->update(['shipping_label_queued_at' => now()]);

        return $eligible->count();
    }

    /**
     * Pesanan yang labelnya layak disiapkan tetapi belum tersimpan (atau simpanannya
     * kedaluwarsa karena resi berubah), dan belum diantrekan dalam $retryMinutes terakhir.
     *
     * @return Collection<int, SalesOrder>
     */
    public static function pending(int $retryMinutes = 30, int $days = 3, int $limit = 300): Collection
    {
        return SalesOrder::withoutGlobalScope('warehouse_access')
            ->with(['shopeeShop', 'tiktokShop'])
            ->whereIn('status', SalesOrder::RESERVING)
            ->where('delivery_type', 'courier')
            ->where(fn ($q) => $q->whereNotNull('shopee_shop_id')->orWhereNotNull('tiktok_shop_id'))
            ->where(fn ($q) => $q->whereNull('shipping_label_path')->orWhereColumn('shipping_label_cached_for', '!=', 'tracking_number'))
            ->where(fn ($q) => $q->whereNull('shipping_label_queued_at')->orWhere('shipping_label_queued_at', '<', now()->subMinutes($retryMinutes)))
            ->where('updated_at', '>=', now()->subDays($days))
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->filter->hasShippingLabel()
            ->values();
    }

    /** Hapus file label pesanan yang sudah lama dikirim atau dibatalkan. */
    public function prune(int $days = 30): int
    {
        $orders = SalesOrder::withoutGlobalScope('warehouse_access')
            ->whereNotNull('shipping_label_path')
            ->where(fn ($q) => $q->where('status', 'cancelled')->orWhere('shipped_at', '<', now()->subDays($days)))
            ->get();

        foreach ($orders as $order) {
            $this->forget($order);
        }

        return $orders->count();
    }
}
