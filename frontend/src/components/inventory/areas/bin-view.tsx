import { ChevronRightIcon, ClockIcon, MapPinIcon, PencilSquareIcon, QrCodeIcon, ViewColumnsIcon } from "@heroicons/react/24/outline";
import type { AreaBin, AreaBinChoice } from "@/lib/types";
import { num } from "@/lib/format";
import { PageHead } from "@/components/ui/page-head";
import { AppLink } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { TypeBadge } from "@/components/inventory/type-badge";
import { InactiveBanner, RestockCard, SkusTable } from "./area-shared";

/** Kode bin ada di beberapa gudang: pilih gudangnya dulu. */
export function BinChooseView({ code, choices }: { code: string; choices: AreaBinChoice[] }) {
  return (
    <>
      <PageHead title={`Bin ${code}`} description="Kode bin ini ada di beberapa gudang. Pilih gudangnya." icon={MapPinIcon} crumb={{ label: `Bin ${code}` }} />
      <div className="card divide-y divide-slate-100" data-testid="bin-choose">
        {choices.map((choice) => (
          <AppLink key={choice.url} href={choice.url} className="flex items-center justify-between gap-3 px-5 py-3 hover:bg-slate-50/60">
            <span>
              <span className="font-medium text-slate-900">{choice.warehouse}</span>
              <span className="block text-xs text-slate-500">{choice.path}</span>
            </span>
            <ChevronRightIcon className="size-5 text-slate-400" />
          </AppLink>
        ))}
      </div>
    </>
  );
}

/** Halaman bin (tujuan QR label bin): stok per SKU di bin itu dan riwayat mutasinya. */
export function BinView({ data, pageHref }: { data: AreaBin; pageHref: (page: number) => string }) {
  const { bin, recent, ledger, summary } = data;
  const path = [`Gudang ${bin.warehouse.code}`, bin.zone ? `Zona ${bin.zone.code}` : null, bin.rack ? `Rak ${bin.rack.code}` : null].filter(Boolean).join(" · ");
  const detail = [bin.level ? `Level ${bin.level}` : null, bin.position ? `Posisi ${bin.position}` : null, bin.type, bin.max_qty ? `Kapasitas ${num(bin.max_qty)}` : null].filter(Boolean).join(" · ");
  const crumbs = [...(bin.zone ? [{ label: `Zona ${bin.zone.code}`, href: bin.zone.url }] : []), ...(bin.rack ? [{ label: `Rak ${bin.rack.code}`, href: bin.rack.url }] : [])];

  return (
    <>
      <PageHead title={`Bin ${bin.code}`} description={`${path} · ${detail}`} icon={MapPinIcon} crumbs={crumbs} current={bin.code}>
        {bin.rack && (
          <AppLink href={bin.rack.url} className="btn-secondary">
            <ViewColumnsIcon className="size-5" /> Isi Rak
          </AppLink>
        )}
        {data.urls.labels && (
          <a href={data.urls.labels} className="btn-secondary">
            <QrCodeIcon className="size-5" /> Cetak Label
          </a>
        )}
        {data.urls.edit && (
          <AppLink href={data.urls.edit} className="btn-secondary">
            <PencilSquareIcon className="size-5" /> Edit Bin
          </AppLink>
        )}
      </PageHead>

      {!bin.is_active && <InactiveBanner text="Bin ini nonaktif; tidak bisa dipilih di transaksi baru." />}

      <div className="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4" data-testid="bin-summary">
        <div className="card p-4">
          <p className="text-xs text-slate-500">Stok di bin ini</p>
          <p className="mt-1 text-2xl font-semibold text-slate-900 tabular-nums">
            {num(summary.qty)} <span className="text-sm font-normal text-slate-500">pcs</span>
          </p>
          <p className="mt-1 text-xs text-slate-500">
            {num(summary.skus)} SKU{bin.max_qty ? ` · ${num(Math.max(0, bin.max_qty - summary.qty))} sisa kapasitas` : ""}
          </p>
        </div>
        <div className="card p-4">
          <p className="flex items-center gap-1 text-xs text-slate-500">
            Mutasi 30 hari <Hint text="Jumlah baris mutasi yang menyentuh bin ini 30 hari terakhir: masuk (penerimaan, transfer masuk) dan keluar (pesanan, transfer keluar)." />
          </p>
          <p className="mt-1 text-2xl font-semibold text-slate-900 tabular-nums">{num(recent.moves)}</p>
          <p className="mt-1 text-xs">
            <span className="text-emerald-600">+{num(recent.in)} masuk</span> · <span className="text-rose-600">−{num(recent.out)} keluar</span>
          </p>
        </div>
        <div className="card p-4">
          <p className="text-xs text-slate-500">Mutasi terakhir</p>
          <p className="mt-1 text-2xl font-semibold text-slate-900 tabular-nums">{recent.last_at ?? "—"}</p>
          <p className="mt-1 text-xs text-slate-500">{recent.last_at_human ?? "Belum pernah ada mutasi"}</p>
        </div>
        <RestockCard
          summary={summary}
          hint="SKU di bin ini yang saran belinya > 0 menurut laporan Saran Pembelian."
          sub={summary.missing ? `${num(summary.missing)} SKU seharusnya di sini tapi kosong` : summary.area ? `Ditandai ${summary.area}` : "Semua lokasi tetap terisi"}
        />
      </div>

      <SkusTable skus={data.skus} missing={data.missing} summary={summary} classes={data.classes} />

      <div className="card mt-5" data-testid="ledger-card">
        <div className="flex flex-col gap-2 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
          <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
            <ClockIcon className="size-5 text-slate-400" /> Riwayat mutasi bin
          </h2>
          <p className="text-xs text-slate-500">Terbaru di atas. Transfer menampilkan bin asal / tujuan.</p>
        </div>
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className="h-8 px-4 py-0 font-normal">Tanggal</th>
                <th className="h-8 px-4 py-0 font-normal">Jenis</th>
                <th className="h-8 px-4 py-0 font-normal">SKU / Barang</th>
                <th className="h-8 px-4 py-0 text-right font-normal">Masuk</th>
                <th className="h-8 px-4 py-0 text-right font-normal">Keluar</th>
                <th className="h-8 px-4 py-0 font-normal">Dokumen / Referensi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {ledger.rows.map((row) => (
                <tr key={row.id} className="hover:bg-slate-50/60" data-testid="ledger-row">
                  <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">{row.date}</td>
                  <td className="px-4 py-2.5 whitespace-nowrap">
                    <TypeBadge type={row.type} />
                    {row.counterpart && <p className="mt-0.5 font-mono text-[11px] text-slate-500">{row.counterpart}</p>}
                  </td>
                  <td className="px-4 py-2.5 whitespace-nowrap">
                    <p className="font-mono font-medium text-slate-900">{row.sku ?? "—"}</p>
                    <p className="text-xs text-slate-500">{row.name}</p>
                  </td>
                  <td className="px-4 py-2.5 text-right text-emerald-600 tabular-nums">{row.qty_in ? `+${num(row.qty_in)}` : ""}</td>
                  <td className="px-4 py-2.5 text-right text-rose-600 tabular-nums">{row.qty_out ? `−${num(row.qty_out)}` : ""}</td>
                  <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">
                    {row.movement.url ? (
                      <AppLink href={row.movement.url} className="font-mono text-brand-600 hover:underline">
                        {row.movement.number}
                      </AppLink>
                    ) : (
                      <span className="font-mono">{row.movement.number}</span>
                    )}
                    {row.movement.reference && <span className="text-xs text-slate-500"> · {row.movement.reference}</span>}
                  </td>
                </tr>
              ))}
              {ledger.rows.length === 0 && (
                <tr>
                  <td colSpan={6} className="px-5 py-10 text-center text-sm text-slate-500">
                    Belum ada mutasi yang menyentuh bin ini.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
        {ledger.pagination.last_page > 1 && (
          <div className="border-t border-slate-100 px-5 py-4">
            <Pagination {...ledger.pagination} current={ledger.pagination.current_page} last={ledger.pagination.last_page} href={pageHref} />
          </div>
        )}
      </div>
    </>
  );
}
