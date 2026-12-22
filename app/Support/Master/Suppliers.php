<?php

namespace App\Support\Master;

use App\Models\DamagedDocument;
use App\Models\Supplier;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Query daftar, ekspor & aturan hapus Supplier, dipakai halaman Blade dan API Next.js. */
class Suppliers
{
    public const PER_PAGE = 15;

    public static function query(Request $request): Builder
    {
        return Supplier::query()
            ->withCount('receipts')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search');
                $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('contact_name', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%"));
            })
            ->when($request->filled('status'), fn ($query) => $query->where('is_active', $request->input('status') === 'active'))
            ->orderBy('name');
    }

    public static function export(Builder $query): BinaryFileResponse
    {
        return XlsxExport::download('supplier-'.now()->format('Ymd-His').'.xlsx',
            ['Kode', 'Nama', 'Kontak', 'Telepon', 'Email', 'Alamat', 'Kota', 'NPWP', 'Termin', 'Jumlah Penerimaan', 'Status', 'Catatan'],
            $query->lazy(500)->map(fn ($s) => [
                $s->code, $s->name, $s->contact_name, $s->phone, $s->email, $s->address, $s->city, $s->npwp, $s->paymentTermLabel(),
                $s->receipts_count, $s->is_active ? 'Aktif' : 'Nonaktif', $s->notes,
            ]));
    }

    /** Alasan supplier tidak bisa dihapus, atau null bila boleh. */
    public static function blocker(Supplier $supplier): ?string
    {
        $used = $supplier->receipts()->exists() || DamagedDocument::withoutGlobalScope('warehouse_access')->where('supplier_id', $supplier->id)->exists();

        return $used
            ? "Supplier {$supplier->name} sudah punya penerimaan barang atau retur barang rusak sehingga tidak bisa dihapus. Nonaktifkan supplier ini sebagai gantinya."
            : null;
    }
}
