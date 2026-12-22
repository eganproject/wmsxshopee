<?php

namespace App\Support\Sales;

use App\Models\QcExemptVariant;
use App\Models\QcManualCount;
use App\Models\QcSubstitution;
use App\Models\ScanDuplicateAttempt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Query riwayat QC kemas (substitusi SKU, hitung manual, scan resi ganda) dan daftar SKU
 * tanpa scan, dipakai halaman Blade (QcLogController, termasuk ekspor Excel) dan API Next.js.
 */
class QcLogs
{
    public const PER_PAGE = 50;

    /** @return array{0: Carbon, 1: Carbon} */
    public static function range(Request $request): array
    {
        $from = $request->date('from') ?? now()->subDays(29);
        $to = $request->date('to') ?? now();

        return $to->lt($from) ? [$to, $from] : [$from, $to];
    }

    /** @return Builder<QcSubstitution> */
    public static function substitutions(Request $request): Builder
    {
        [$from, $to] = self::range($request);
        $search = trim((string) $request->input('search'));

        return QcSubstitution::query()
            ->with(['order.warehouse', 'fromVariant.product', 'toVariant.product', 'user'])
            // Pesanan di luar akses gudang user tidak ikut tampil.
            ->whereHas('order', fn (Builder $q) => $q->when($request->filled('warehouse'), fn ($q) => $q->where('warehouse_id', $request->integer('warehouse'))))
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('reason', 'like', "%{$search}%")
                ->orWhereHas('order', fn ($o) => $o->where('number', 'like', "%{$search}%")->orWhere('tracking_number', 'like', "%{$search}%"))
                ->orWhereHas('fromVariant', fn ($v) => $v->where('sku', 'like', "%{$search}%"))
                ->orWhereHas('toVariant', fn ($v) => $v->where('sku', 'like', "%{$search}%"))))
            ->latest('id');
    }

    /** @return Builder<QcManualCount> */
    public static function manual(Request $request): Builder
    {
        [$from, $to] = self::range($request);
        $search = trim((string) $request->input('search'));

        return QcManualCount::query()
            ->with(['order.warehouse', 'variant.product', 'user'])
            ->whereHas('order', fn (Builder $q) => $q->when($request->filled('warehouse'), fn ($q) => $q->where('warehouse_id', $request->integer('warehouse'))))
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($request->filled('user'), fn (Builder $q) => $q->where('user_id', $request->integer('user')))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('reason', 'like', "%{$search}%")
                ->orWhereHas('order', fn ($o) => $o->where('number', 'like', "%{$search}%")->orWhere('tracking_number', 'like', "%{$search}%"))
                ->orWhereHas('variant', fn ($v) => $v->where('sku', 'like', "%{$search}%"))))
            ->latest('id');
    }

    /**
     * Rekap hitung manual per petugas dalam rentang yang sama: siapa yang paling sering menghitung tanpa scan.
     *
     * @return Collection<int, QcManualCount>
     */
    public static function manualByUser(Request $request): Collection
    {
        [$from, $to] = self::range($request);

        return QcManualCount::query()
            ->selectRaw('user_id, count(*) as rows_count, sum(qty) as qty_sum')
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->whereHas('order', fn (Builder $q) => $q->when($request->filled('warehouse'), fn ($q) => $q->where('warehouse_id', $request->integer('warehouse'))))
            ->groupBy('user_id')
            ->orderByDesc('rows_count')
            ->with('user')
            ->get();
    }

    /** @return Builder<ScanDuplicateAttempt> */
    public static function duplicates(Request $request): Builder
    {
        [$from, $to] = self::range($request);
        $search = trim((string) $request->input('search'));

        return ScanDuplicateAttempt::query()
            ->with(['order', 'warehouse', 'user'])
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($request->filled('warehouse'), fn ($q) => $q->where('warehouse_id', $request->integer('warehouse')))
            ->when(array_key_exists((string) $request->input('context'), ScanDuplicateAttempt::CONTEXTS), fn ($q) => $q->where('context', $request->input('context')))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('code', 'like', "%{$search}%")
                ->orWhereHas('order', fn ($o) => $o->where('number', 'like', "%{$search}%"))))
            ->latest('id');
    }

    /** @return Builder<QcExemptVariant> */
    public static function exempt(Request $request): Builder
    {
        $search = trim((string) $request->input('search'));

        return QcExemptVariant::query()
            ->with(['variant.product', 'creator'])
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('reason', 'like', "%{$search}%")
                ->orWhereHas('variant', fn ($v) => $v->where('sku', 'like', "%{$search}%")
                    ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$search}%")))))
            ->latest('id');
    }
}
