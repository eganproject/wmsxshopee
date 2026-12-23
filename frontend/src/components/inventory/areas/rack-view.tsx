import clsx from "clsx";
import { MapPinIcon, PencilSquareIcon, QrCodeIcon, Squares2X2Icon, ViewColumnsIcon } from "@heroicons/react/24/outline";
import type { AreaRack } from "@/lib/types";
import { num } from "@/lib/format";
import { PageHead } from "@/components/ui/page-head";
import { AppLink } from "@/components/ui/app-link";
import { CLASS_DOT, classOf, InactiveBanner, SkusTable, SummaryCards } from "./area-shared";

/** Halaman isi rak (tujuan QR label A6 rak): ringkasan, kartu per bin, dan SKU. */
export function RackView({ data }: { data: AreaRack }) {
  const { rack, zone } = data;
  const title = `Rak ${rack.code}`;
  const description = [`Gudang ${zone.warehouse.code}`, `Zona ${zone.code}${zone.name ? ` (${zone.name})` : ""}`, zone.moving_area, `${num(rack.levels)} level`, `${num(rack.bins_count)} bin`]
    .filter(Boolean)
    .join(" · ");

  return (
    <>
      <PageHead title={rack.name ? `${title} · ${rack.name}` : title} description={description} icon={ViewColumnsIcon} crumb={{ label: `Zona ${zone.code}`, href: zone.url }} current={rack.code}>
        <AppLink href={zone.url} className="btn-secondary">
          <Squares2X2Icon className="size-5" /> Isi Zona
        </AppLink>
        {data.urls.labels && (
          <a href={data.urls.labels} className="btn-secondary">
            <QrCodeIcon className="size-5" /> Cetak Label A6
          </a>
        )}
        {data.urls.edit && (
          <AppLink href={data.urls.edit} className="btn-secondary">
            <PencilSquareIcon className="size-5" /> Edit Rak
          </AppLink>
        )}
      </PageHead>

      {!rack.is_active && <InactiveBanner text="Rak ini nonaktif; tidak bisa dipilih di transaksi baru." />}

      <SummaryCards summary={data.summary} classes={data.classes} kind="rak" />

      <div className="card mb-5" data-testid="bins-card">
        <div className="flex flex-col gap-2 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
          <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
            <MapPinIcon className="size-5 text-slate-400" /> Isi per bin
          </h2>
          <p className="text-xs text-slate-500">Urut level lalu posisi. Titik warna = kelas perputaran SKU.</p>
        </div>
        {data.bins.length === 0 ? (
          <p className="px-5 py-8 text-center text-sm text-slate-500">Rak ini belum punya lokasi bin.</p>
        ) : (
          <div className="grid gap-px bg-slate-100 sm:grid-cols-2 xl:grid-cols-3">
            {data.bins.map((bin) => (
              <div key={bin.id} className={clsx("bg-white p-3", !bin.qty && "bg-slate-50/70")} data-testid="bin-card">
                <div className="flex items-center justify-between gap-2">
                  <p className="font-mono text-sm font-semibold text-slate-900">
                    <AppLink href={bin.url} className="hover:underline">
                      {bin.code}
                    </AppLink>
                    {!bin.active && <span className="ml-1 rounded-full bg-slate-100 px-2 py-0.5 font-sans text-[11px] font-normal text-slate-500">Nonaktif</span>}
                  </p>
                  <p className="text-xs text-slate-500">
                    {bin.level ? `Lv ${bin.level}` : ""} {bin.position ? `· P${bin.position}` : ""} ·{" "}
                    <span className={bin.qty ? "font-semibold text-slate-900" : ""}>{bin.qty ? `${num(bin.qty)} pcs` : "kosong"}</span>
                    {bin.max_qty ? <span className="text-slate-400"> / {num(bin.max_qty)}</span> : null}
                  </p>
                </div>
                {bin.items.length > 0 && (
                  <ul className="mt-2 space-y-1">
                    {bin.items.map((item) => {
                      const cls = classOf(data.classes, item.class);

                      return (
                        <li key={item.id} className="flex items-start justify-between gap-2 text-xs">
                          <span className="flex min-w-0 items-start gap-1.5">
                            <span className={clsx("mt-1 size-2 shrink-0 rounded-full", cls ? CLASS_DOT[cls.color] : "bg-slate-200")} title={cls ? cls.label : "Belum ada data perputaran"} />
                            <span className="min-w-0">
                              <span className="font-mono font-medium text-slate-900">{item.sku}</span> <span className="text-slate-500">{item.name}</span>
                            </span>
                          </span>
                          <span className="shrink-0 font-semibold text-slate-900 tabular-nums">{num(item.qty)}</span>
                        </li>
                      );
                    })}
                  </ul>
                )}
              </div>
            ))}
          </div>
        )}
      </div>

      <SkusTable skus={data.skus} missing={data.missing} summary={data.summary} classes={data.classes} />
    </>
  );
}
