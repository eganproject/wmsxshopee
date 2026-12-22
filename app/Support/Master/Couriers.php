<?php

namespace App\Support\Master;

use App\Models\Courier;
use App\Models\SalesOrder;
use App\Models\ShipmentHandover;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Query daftar, ekspor & aturan hapus Kurir, dipakai halaman Blade dan API Next.js. */
class Couriers
{
    public const PER_PAGE = 15;

    public static function query(Request $request): Builder
    {
        return Courier::query()
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search');
                $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
            })
            ->when($request->filled('status'), fn ($query) => $query->where('is_active', $request->input('status') === 'active'))
            ->orderBy('name');
    }

    public static function export(Builder $query): BinaryFileResponse
    {
        return XlsxExport::download('kurir-'.now()->format('Ymd-His').'.xlsx',
            ['Kode', 'Nama', 'Layanan', 'Kontak', 'Telepon', 'Batas Pickup', 'URL Lacak', 'Status', 'Catatan'],
            $query->lazy(500)->map(fn ($c) => [
                $c->code, $c->name, collect($c->services ?? [])->map(fn ($s) => trim(($s['code'] ?? '').' '.($s['name'] ?? '')))->implode(', '), $c->contact_name, $c->contact_phone,
                $c->pickup_cutoff ? substr((string) $c->pickup_cutoff, 0, 5) : null, $c->tracking_url, $c->is_active ? 'Aktif' : 'Nonaktif', $c->notes,
            ]));
    }

    /**
     * Alasan kurir tidak bisa dihapus, atau null bila boleh. Pesanan & manifest menyimpan kurirnya;
     * menghapus kurir akan mengosongkan kurir di riwayat pengiriman, jadi kurir yang sudah dipakai hanya bisa dinonaktifkan.
     */
    public static function blocker(Courier $courier): ?string
    {
        $used = SalesOrder::withoutGlobalScope('warehouse_access')->where('courier_id', $courier->id)->exists()
            || ShipmentHandover::withoutGlobalScope('warehouse_access')->where('courier_id', $courier->id)->exists();

        return $used
            ? "Kurir {$courier->name} sudah dipakai pesanan sehingga tidak bisa dihapus. Nonaktifkan kurir ini sebagai gantinya."
            : null;
    }
}
