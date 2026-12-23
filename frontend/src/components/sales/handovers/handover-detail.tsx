import { ArrowLeftIcon, PaperAirplaneIcon, PrinterIcon } from "@heroicons/react/24/outline";
import type { HandoverDetail } from "@/lib/types";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { AppLink } from "@/components/ui/app-link";
import { SalesPageHead } from "../sales-page";
import { HandoverStatus, OrderRows } from "./handovers-view";

/** Detail manifest serah terima (padanan sales/handovers/show.blade.php). */
export function HandoverDetailView({ data }: { data: HandoverDetail }) {
  const { handover: h } = data;

  return (
    <>
      <SalesPageHead
        title={`Manifest ${h.number}`}
        description={`${h.warehouse} · ${h.courier} · ${h.date}`}
        icon={PaperAirplaneIcon}
        crumbs={[{ label: "Serah Terima", href: "/serah-terima" }]}
        current={h.number}
      >
        <a href={data.urls.manifest} target="_blank" rel="noreferrer" className="btn-secondary">
          <PrinterIcon className="size-5" /> Cetak Manifest
        </a>
        <AppLink href={data.urls.list} className="btn-secondary">
          <ArrowLeftIcon className="size-5" /> Kembali
        </AppLink>
      </SalesPageHead>

      <div className="card mb-6 grid gap-5 p-5 sm:grid-cols-4">
        <div>
          <p className="text-xs text-slate-500">
            <span className="whitespace-nowrap">
              Status <Hint text="Manifest hari ini masih terbuka dan akan bertambah setiap paket di-scan. Manifest hari sebelumnya otomatis selesai." />
            </span>
          </p>
          <div className="mt-1 text-sm font-medium text-slate-900">
            <HandoverStatus open={h.is_open} /> {h.is_open && <span className="ml-1 text-slate-600">masih bisa bertambah</span>}
          </div>
        </div>
        <div>
          <p className="text-xs text-slate-500">Scan Terakhir</p>
          <p className="mt-1 text-sm font-medium text-slate-900">{h.last_scan ?? "—"}</p>
        </div>
        <div>
          <p className="text-xs text-slate-500">Dibuat Oleh</p>
          <p className="mt-1 text-sm font-medium text-slate-900">{h.creator ?? "—"}</p>
        </div>
        <div>
          <p className="text-xs text-slate-500">Jumlah Paket</p>
          <p className="mt-1 text-sm font-medium text-slate-900" data-testid="orders-count">
            {num(h.orders_count)}
          </p>
        </div>
        {h.signed && (
          <div className="flex items-center gap-4 border-t border-slate-100 pt-4 sm:col-span-4">
            {h.signed.signature_url && (
              // eslint-disable-next-line @next/next/no-img-element
              <img src={h.signed.signature_url} alt="Tanda tangan kurir" className="h-16 rounded-lg border border-slate-200 bg-white p-1" />
            )}
            <div>
              <p className="text-xs text-slate-500">Diterima Kurir (tanda tangan dari aplikasi)</p>
              <p className="mt-1 text-sm font-medium text-slate-900">
                {h.signed.receiver} · {h.signed.at}
              </p>
            </div>
          </div>
        )}
      </div>

      <div className="card">
        <div className="px-5 py-3">
          <h2 className="text-base font-semibold text-slate-900">Paket Diserahkan</h2>
        </div>
        <OrderRows rows={data.orders} empty="Belum ada paket yang di-scan." />
      </div>
    </>
  );
}
