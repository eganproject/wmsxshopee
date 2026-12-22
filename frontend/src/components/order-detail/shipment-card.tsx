import clsx from "clsx";
import { BuildingStorefrontIcon, TruckIcon } from "@heroicons/react/24/outline";
import type { OrderDetail } from "@/lib/types";
import { Hint } from "@/components/ui/hint";

/** Kartu pengaturan pengiriman: cara kirim, jadwal / resi, jejak QC & serah terima. */
export function ShipmentCard({ shipment }: { shipment: NonNullable<OrderDetail["shipment"]> }) {
  const MethodIcon = shipment.method === "dropoff" ? BuildingStorefrontIcon : TruckIcon;

  return (
    <div className="card mb-6 grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4" data-testid="shipment-card">
      <div>
        <p className="text-xs text-slate-500">
          Cara <span className="whitespace-nowrap">Kirim <Hint text="Pickup: kurir menjemput di gudang. Drop Off: paket diantar ke cabang / agen kurir." /></span>
        </p>
        <p className="mt-1 flex items-center gap-1.5 text-sm font-medium text-slate-900">
          {shipment.method && <MethodIcon className="size-4 text-slate-400" />}
          {shipment.method_label}
        </p>
        {shipment.arranged && <p className="text-xs text-slate-500">{shipment.arranged}</p>}
      </div>
      <div className="lg:col-span-2">
        <p className="text-xs text-slate-500">{shipment.detail.label}</p>
        <p className={clsx("mt-1 text-sm text-slate-900", shipment.detail.mono ? "font-mono" : "font-medium")}>{shipment.detail.value}</p>
        {shipment.detail.note && <p className="text-xs text-slate-500">{shipment.detail.note}</p>}
        {shipment.deadline && <p className={clsx("mt-1 text-xs", shipment.deadline.past ? "font-medium text-rose-600" : "text-slate-500")}>{shipment.deadline.label}</p>}
      </div>
      <div>
        <p className="text-xs text-slate-500">
          QC &amp; Serah{" "}
          <span className="whitespace-nowrap">
            Terima <Hint text="Jejak pengecekan: label resi dicetak, barang di-scan saat QC kemas, lalu resi di-scan saat serah terima ke kurir." />
          </span>
        </p>
        <div className="mt-1 space-y-0.5 text-xs text-slate-600">
          <p>Label resi: {shipment.label_print}</p>
          {shipment.qc_checker && <p>QC scan: {shipment.qc_checker}</p>}
          {shipment.packing_photo_url && (
            <p>
              <a href={shipment.packing_photo_url} target="_blank" rel="noreferrer" className="text-brand-600 hover:underline">
                Lihat foto paket (QC)
              </a>
            </p>
          )}
          {shipment.handover && (
            <p>
              Serah terima:{" "}
              {shipment.handover.url ? (
                <a href={shipment.handover.url} className="font-mono text-brand-600 hover:underline">
                  {shipment.handover.number}
                </a>
              ) : (
                <span className="font-mono">{shipment.handover.number}</span>
              )}
            </p>
          )}
        </div>
      </div>
    </div>
  );
}
