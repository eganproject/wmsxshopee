import clsx from "clsx";
import { CubeIcon, ExclamationTriangleIcon, MapPinIcon } from "@heroicons/react/24/outline";
import { MapPinIcon as MapPinSolidIcon } from "@heroicons/react/24/solid";
import type { AdviceTone, AreaMissingRow, AreaSkuRow, AreaSummary, MovingClass, MovingClassKey } from "@/lib/types";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { AppLink } from "@/components/ui/app-link";

export const CLASS_DOT: Record<MovingClass["color"], string> = { emerald: "bg-emerald-500", sky: "bg-sky-500", amber: "bg-amber-500", slate: "bg-slate-400" };
const CLASS_TEXT: Record<MovingClass["color"], string> = { emerald: "text-emerald-600", sky: "text-sky-600", amber: "text-amber-600", slate: "text-slate-500" };
export const TONE: Record<AdviceTone, string> = {
  emerald: "bg-emerald-50 text-emerald-700",
  sky: "bg-sky-50 text-sky-700",
  amber: "bg-amber-50 text-amber-800",
  rose: "bg-rose-50 text-rose-700",
  slate: "bg-slate-100 text-slate-600",
};

export function classOf(classes: MovingClass[], key: MovingClassKey | null): MovingClass | null {
  return key ? (classes.find((c) => c.key === key) ?? null) : null;
}

/** Pil kelas perputaran (Fast / Medium / Slow / Tidak Bergerak). */
export function ClassBadge({ cls }: { cls: MovingClass | null }) {
  if (!cls) return <span className="text-xs text-slate-400">Belum ada data</span>;

  return <span className={clsx("rounded-full px-2.5 py-0.5 text-xs font-medium", TONE[cls.color])}>{cls.label}</span>;
}

export function InactiveBanner({ text }: { text: string }) {
  return (
    <div className="mb-4 flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-800" data-testid="inactive-banner">
      <ExclamationTriangleIcon className="size-5" /> {text}
    </div>
  );
}

/** Empat kartu ringkasan isi zona/rak: SKU, bin terisi, perlu restock, perputaran. */
export function SummaryCards({ summary, classes, kind }: { summary: AreaSummary; classes: MovingClass[]; kind: "zona" | "rak" }) {
  return (
    <div className="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4" data-testid="summary-cards">
      <div className="card p-4">
        <p className="text-xs text-slate-500">SKU di {kind} ini</p>
        <p className="mt-1 text-2xl font-semibold text-slate-900 tabular-nums">{num(summary.skus)}</p>
        <p className="mt-1 text-xs text-slate-500">Total {num(summary.qty)} pcs</p>
      </div>
      <div className="card p-4">
        <p className="text-xs text-slate-500">Bin terisi</p>
        <p className="mt-1 text-2xl font-semibold text-slate-900 tabular-nums">
          {num(summary.filled)} <span className="text-sm font-normal text-slate-500">/ {num(summary.bins)}</span>
        </p>
        <p className="mt-1 text-xs text-slate-500">{num(summary.empty)} bin kosong</p>
      </div>
      <RestockCard
        summary={summary}
        hint="SKU di sini yang saran belinya > 0 menurut laporan Saran Pembelian (stok minimum per gudang + rata-rata penjualan)."
        sub={summary.missing ? `${num(summary.missing)} SKU seharusnya di sini tapi kosong` : "Semua lokasi tetap terisi"}
      />
      <div className="card p-4">
        <p className="flex items-center gap-1 text-xs text-slate-500">
          Perputaran {summary.lookback} hari <Hint text="Kelas Fast / Medium / Slow / Tidak Bergerak dari laporan Fast/Slow Moving gudang ini." />
        </p>
        <div className="mt-1.5 flex flex-wrap gap-x-3 gap-y-1 text-sm tabular-nums">
          {classes.map((c) => (
            <span key={c.key} className={CLASS_TEXT[c.color]}>
              <span className="font-semibold">{num(summary.classes[c.key])}</span> <span className="text-xs">{c.short}</span>
            </span>
          ))}
        </div>
        {summary.area && <p className="mt-1 text-xs text-slate-500">Ditandai {summary.area}</p>}
      </div>
    </div>
  );
}

export function RestockCard({ summary, hint, sub }: { summary: AreaSummary; hint: string; sub: string }) {
  return (
    <div className="card p-4">
      <p className="flex items-center gap-1 text-xs text-slate-500">
        Perlu restock <Hint text={hint} />
      </p>
      <p className={clsx("mt-1 text-2xl font-semibold tabular-nums", summary.restock ? "text-rose-600" : "text-emerald-600")}>{num(summary.restock)}</p>
      <p className="mt-1 text-xs text-slate-500">{sub}</p>
    </div>
  );
}

/** Tabel SKU di area ini + tabel "seharusnya di sini, tapi kosong" (padanan inventory/areas/_skus.blade.php). */
export function SkusTable({ skus, missing, summary, classes }: { skus: AreaSkuRow[]; missing: AreaMissingRow[]; summary: AreaSummary; classes: MovingClass[] }) {
  return (
    <>
      <div className="card" data-testid="skus-card">
        <div className="flex flex-col gap-2 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
          <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
            <CubeIcon className="size-5 text-slate-400" /> Barang di sini
          </h2>
          <p className="text-xs text-slate-500">Diurutkan dari yang paling perlu perhatian. Tersedia = stok gudang dikurangi cadangan pesanan.</p>
        </div>
        {skus.length === 0 ? (
          <div className="px-5 py-12 text-center">
            <span className="mx-auto flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
              <CubeIcon className="size-6" />
            </span>
            <p className="mt-4 font-medium text-slate-800">Belum ada barang di sini</p>
            <p className="text-sm text-slate-500">Stok yang diterima atau dipindah ke bin di area ini akan muncul di sini.</p>
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="min-w-full text-sm">
              <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
                <tr>
                  <th className="h-8 px-4 py-0 font-normal">SKU / Barang</th>
                  <th className="h-8 px-4 py-0 text-right font-normal">
                    <span className="whitespace-nowrap">
                      Qty di sini <Hint text="Stok fisik di bin-bin dalam area ini, dirinci per bin." />
                    </span>
                  </th>
                  <th className="h-8 px-4 py-0 text-right font-normal">
                    <span className="whitespace-nowrap">
                      Tersedia gudang <Hint text="Stok seluruh gudang dikurangi cadangan pesanan; angka kecil = stok minimum gudang bila ada." />
                    </span>
                  </th>
                  <th className="h-8 px-4 py-0 font-normal">
                    <span className="whitespace-nowrap">
                      Perputaran <Hint text={`Kelas dan qty terjual ${summary.lookback} hari terakhir, plus perkiraan berapa hari stok cukup.`} />
                    </span>
                  </th>
                  <th className="h-8 px-4 py-0 font-normal">Rekomendasi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {skus.map((row) => (
                  <tr key={row.id} className="align-top hover:bg-slate-50/60" data-testid="sku-row">
                    <td className="px-4 py-2.5 whitespace-nowrap">
                      <p className="font-mono font-medium text-slate-900">{row.sku}</p>
                      <p className="max-w-56 truncate text-xs text-slate-500" title={`${row.product_name}${row.variant_name ? ` / ${row.variant_name}` : ""}`}>
                        {row.product_name}
                        {row.variant_name && (
                          <>
                            {" "}
                            <span className="text-slate-400">/</span> {row.variant_name}
                          </>
                        )}
                      </p>
                    </td>
                    <td className="px-4 py-2.5 text-right">
                      <p className="font-semibold text-slate-900 tabular-nums">
                        {num(row.qty)} <span className="text-xs font-normal text-slate-500">{row.unit}</span>
                      </p>
                      <p className="mt-0.5 flex flex-wrap justify-end gap-1">
                        {row.bins.map((bin) => (
                          <AppLink
                            key={bin.id}
                            href={bin.url}
                            className="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[11px] text-slate-600 hover:bg-slate-200"
                            title={bin.fixed ? "Lokasi tetap SKU ini" : "Bukan lokasi tetap"}
                          >
                            {bin.code} <span className="font-sans font-semibold text-slate-900">{num(bin.qty)}</span>
                            {bin.fixed && <MapPinSolidIcon className="ml-0.5 inline size-3 text-brand-600" />}
                          </AppLink>
                        ))}
                      </p>
                    </td>
                    <td className="px-4 py-2.5 text-right tabular-nums">
                      <p className={row.below_min ? "font-semibold text-rose-600" : "text-slate-900"}>{num(row.available)}</p>
                      {row.min_stock !== null && <p className="text-xs text-slate-500">min {num(row.min_stock)}</p>}
                    </td>
                    <td className="px-4 py-2.5">
                      <ClassBadge cls={classOf(classes, row.class)} />
                      {row.class && (
                        <p className="mt-1 text-xs text-slate-500">
                          Terjual {num(row.sold)}
                          {row.days_left !== null && row.sold > 0 ? ` · cukup ±${num(row.days_left)} hari` : ""}
                        </p>
                      )}
                    </td>
                    <td className="px-4 py-2.5">
                      <div className="flex flex-col gap-1">
                        {row.advice.map((a, i) => (
                          <span key={i} className={clsx("inline-flex w-fit rounded-md px-2 py-0.5 text-xs", TONE[a.tone])}>
                            {a.text}
                          </span>
                        ))}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {missing.length > 0 && (
        <div className="card mt-5" data-testid="missing-card">
          <div className="border-b border-slate-100 px-5 py-3">
            <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
              <MapPinIcon className="size-5 text-amber-500" /> Seharusnya di sini, tapi kosong
            </h2>
            <p className="mt-0.5 text-xs text-slate-500">
              Lokasi tetap SKU ini ada di area ini, stoknya di sini 0, tetapi gudang masih punya stok di tempat lain. Tarik ke sini lewat Transfer Lokasi atau menu Rapikan Gudang di aplikasi Android.
            </p>
          </div>
          <div className="overflow-x-auto">
            <table className="min-w-full text-sm">
              <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
                <tr>
                  <th className="h-8 px-4 py-0 font-normal">SKU / Barang</th>
                  <th className="h-8 px-4 py-0 font-normal">Lokasi tetap di sini</th>
                  <th className="h-8 px-4 py-0 text-right font-normal">Tersedia gudang</th>
                  <th className="h-8 px-4 py-0 font-normal">Perputaran</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {missing.map((row) => (
                  <tr key={row.id} className="hover:bg-slate-50/60">
                    <td className="px-4 py-2.5">
                      <p className="font-mono font-medium text-slate-900">{row.sku}</p>
                      <p className="text-xs text-slate-500">{row.name}</p>
                    </td>
                    <td className="px-4 py-2.5 font-mono text-xs text-slate-700">{row.bins.join(", ")}</td>
                    <td className="px-4 py-2.5 text-right text-slate-900 tabular-nums">
                      {num(row.available)} <span className="text-xs text-slate-500">{row.unit}</span>
                    </td>
                    <td className="px-4 py-2.5">{row.class && <ClassBadge cls={classOf(classes, row.class)} />}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}
    </>
  );
}
