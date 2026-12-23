import { EyeIcon, PencilSquareIcon, QrCodeIcon, Squares2X2Icon, ViewColumnsIcon } from "@heroicons/react/24/outline";
import type { AreaZone } from "@/lib/types";
import { num } from "@/lib/format";
import { PageHead } from "@/components/ui/page-head";
import { AppLink } from "@/components/ui/app-link";
import { InactiveBanner, SkusTable, SummaryCards } from "./area-shared";

/** Halaman isi zona (tujuan QR label A6 zona): ringkasan, rak-rak di dalamnya, dan SKU. */
export function ZoneView({ data }: { data: AreaZone }) {
  const { zone } = data;
  const title = `Zona ${zone.code}`;
  const description = [`Gudang ${zone.warehouse.code} · ${zone.warehouse.name}`, zone.type, zone.moving_area, `${num(zone.racks_count)} rak`].filter(Boolean).join(" · ");

  return (
    <>
      <PageHead
        title={zone.name ? `${title} · ${zone.name}` : title}
        description={description}
        icon={Squares2X2Icon}
        crumb={data.urls.zones ? { label: "Zona", href: data.urls.zones } : { label: "Zona" }}
        current={zone.code}
      >
        {data.urls.labels && (
          <a href={data.urls.labels} className="btn-secondary">
            <QrCodeIcon className="size-5" /> Cetak Label A6
          </a>
        )}
        {data.urls.edit && (
          <AppLink href={data.urls.edit} className="btn-secondary">
            <PencilSquareIcon className="size-5" /> Edit Zona
          </AppLink>
        )}
      </PageHead>

      {!zone.is_active && <InactiveBanner text="Zona ini nonaktif; tidak bisa dipilih di transaksi baru." />}

      <SummaryCards summary={data.summary} classes={data.classes} kind="zona" />

      <div className="card mb-5" data-testid="racks-card">
        <div className="flex flex-col gap-2 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
          <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
            <ViewColumnsIcon className="size-5 text-slate-400" /> Rak di zona ini
          </h2>
          <p className="text-xs text-slate-500">Klik rak untuk melihat isi per bin.</p>
        </div>
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className="h-8 px-4 py-0 font-normal">Rak</th>
                <th className="h-8 px-4 py-0 text-center font-normal">Level</th>
                <th className="h-8 px-4 py-0 text-center font-normal">Bin terisi</th>
                <th className="h-8 px-4 py-0 text-right font-normal">SKU</th>
                <th className="h-8 px-4 py-0 text-right font-normal">Qty</th>
                <th className="h-8 px-4 py-0 text-right font-normal">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {data.racks.map((rack) => (
                <tr key={rack.id} className="hover:bg-slate-50/60" data-testid="rack-row">
                  <td className="px-4 py-2.5">
                    <AppLink href={rack.url} className="font-mono font-medium text-slate-900 underline decoration-slate-300 underline-offset-2 hover:decoration-slate-900">
                      {rack.code}
                    </AppLink>
                    {rack.name && <span className="ml-1 text-xs text-slate-500">{rack.name}</span>}
                    {!rack.is_active && <span className="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] text-slate-500">Nonaktif</span>}
                  </td>
                  <td className="px-4 py-2.5 text-center text-slate-600 tabular-nums">{rack.levels}</td>
                  <td className="px-4 py-2.5 text-center text-slate-600 tabular-nums">
                    {num(rack.filled)} / {num(rack.bins)}
                  </td>
                  <td className="px-4 py-2.5 text-right text-slate-900 tabular-nums">{num(rack.skus)}</td>
                  <td className="px-4 py-2.5 text-right font-semibold text-slate-900 tabular-nums">{num(rack.qty)}</td>
                  <td className="px-4 py-2.5">
                    <div className="flex items-center justify-end gap-1">
                      <AppLink href={rack.url} className="btn-icon" title="Lihat isi rak">
                        <EyeIcon className="size-5" />
                      </AppLink>
                      {rack.label_url && (
                        <a href={rack.label_url} className="btn-icon" title="Cetak label A6 rak">
                          <QrCodeIcon className="size-5" />
                        </a>
                      )}
                    </div>
                  </td>
                </tr>
              ))}
              {data.racks.length === 0 && (
                <tr>
                  <td colSpan={6} className="px-5 py-8 text-center text-sm text-slate-500">
                    Belum ada rak di zona ini.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>

      <SkusTable skus={data.skus} missing={data.missing} summary={data.summary} classes={data.classes} />
    </>
  );
}
