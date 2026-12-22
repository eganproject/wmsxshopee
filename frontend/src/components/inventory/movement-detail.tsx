import clsx from "clsx";
import { ArrowLeftIcon, LockClosedIcon } from "@heroicons/react/24/outline";
import type { MovementDetail } from "@/lib/types";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { ActivityHistory } from "@/components/order-detail/activity-history";
import { TypeBadge } from "./type-badge";

/** Detail satu dokumen Mutasi Stok: info, baris barang, riwayat. Hanya baca. */
export function MovementDetailView({ data }: { data: MovementDetail }) {
  const { movement: m, items } = data;

  return (
    <>
      <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <h1 className="text-xl font-semibold text-slate-900" data-testid="movement-number">
            {m.number}
          </h1>
          <p className="mt-0.5 text-sm text-slate-500">{m.type.label}</p>
        </div>
        <a href={m.list_url} className="btn-secondary">
          <ArrowLeftIcon className="size-5" /> Kembali
        </a>
      </div>

      <div className="card mb-6 grid gap-5 p-6 sm:grid-cols-2 lg:grid-cols-4">
        <Field label="Jenis">
          <TypeBadge type={m.type} />
        </Field>
        <Field label="Tanggal">{m.date}</Field>
        <Field label="Gudang">{m.warehouse}</Field>
        <Field
          label={
            <span className="whitespace-nowrap">
              Referensi <Hint text="Nomor acuan dokumen asal, misalnya nomor pesanan, PO atau transfer." />
            </span>
          }
        >
          {m.reference ?? "—"}
        </Field>
        <Field label="Dibuat oleh" muted>
          {m.creator ?? "—"} · {m.created_at}
        </Field>
        {m.notes && (
          <div className="sm:col-span-2 lg:col-span-3">
            <p className="text-xs font-medium tracking-wider text-slate-500 uppercase">Catatan</p>
            <p className="mt-1 text-sm whitespace-pre-line text-slate-700">{m.notes}</p>
          </div>
        )}
      </div>

      <div className="card">
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className="px-5 py-3">#</th>
                <th className="px-5 py-3">SKU</th>
                <th className="px-5 py-3">Produk / Varian</th>
                {m.show_from && <th className="px-5 py-3">Lokasi Asal</th>}
                {m.show_to && <th className="px-5 py-3">{m.to_label}</th>}
                <th className="px-5 py-3 text-right">Jumlah</th>
                <th className="px-5 py-3">Keterangan</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {items.map((item) => (
                <tr key={item.no} data-testid="movement-item">
                  <td className="px-5 py-3.5 text-slate-400">{item.no}</td>
                  <td className="px-5 py-3.5 font-mono font-medium text-slate-900">{item.sku}</td>
                  <td className="cell-wrap px-5 py-3.5">
                    <p className="font-medium text-slate-900">{item.product}</p>
                    {item.name && <p className="text-xs text-slate-500">{item.name}</p>}
                  </td>
                  {m.show_from && <td className="px-5 py-3.5 font-mono text-slate-700">{item.from}</td>}
                  {m.show_to && <td className="px-5 py-3.5 font-mono text-slate-700">{item.to}</td>}
                  <td
                    className={clsx(
                      "px-5 py-3.5 text-right font-semibold tabular-nums",
                      m.signed && item.qty > 0 && "text-emerald-600",
                      m.signed && item.qty < 0 && "text-rose-600",
                      !m.signed && "text-slate-900",
                    )}
                  >
                    {m.signed && item.qty > 0 ? "+" : ""}
                    {num(item.qty)} <span className="text-xs font-normal text-slate-500">{item.unit}</span>
                  </td>
                  <td className="cell-wrap px-5 py-3.5 text-slate-600">{item.notes ?? "—"}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      <p className="mt-4 flex items-center gap-1.5 text-xs text-slate-500">
        <LockClosedIcon className="size-4" /> Mutasi yang sudah disimpan tidak bisa diubah. Untuk koreksi, catat penyesuaian stok.
      </p>

      <ActivityHistory history={data.history} />
    </>
  );
}

function Field({ label, children, muted = false }: { label: React.ReactNode; children: React.ReactNode; muted?: boolean }) {
  return (
    <div>
      <p className="text-xs font-medium tracking-wider text-slate-500 uppercase">{label}</p>
      <p className={clsx("mt-1 text-sm", muted ? "text-slate-700" : "font-medium text-slate-900")}>{children}</p>
    </div>
  );
}
