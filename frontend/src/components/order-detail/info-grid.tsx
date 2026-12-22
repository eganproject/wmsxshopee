import clsx from "clsx";
import { HandRaisedIcon } from "@heroicons/react/24/outline";
import type { OrderDetail } from "@/lib/types";
import { Hint } from "@/components/ui/hint";
import { StatusBadge } from "@/components/dashboard/status-badge";

/** Kotak info pesanan: status, tanggal, saluran, gudang, pembeli, alamat, pembayaran, kurir, dibuat oleh, riwayat status, mutasi stok, catatan. */
export function InfoGrid({ data }: { data: OrderDetail }) {
  const { order, info } = data;

  return (
    <div className="card mb-6 grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4" data-testid="order-info">
      <div>
        <p className="text-xs text-slate-500">Status</p>
        <p className="mt-1">
          <StatusBadge status={order.status} label={order.status_label} hint={order.status_hint} />
        </p>
      </div>
      <div>
        <p className="text-xs text-slate-500">Tanggal Pesanan</p>
        <p className="mt-1 text-sm font-medium text-slate-900">{info.order_date}</p>
      </div>
      <div>
        <p className="text-xs text-slate-500">
          Saluran <span className="whitespace-nowrap">Penjualan <Hint text="Asal pesanan: toko Shopee / TikTok atau saluran manual seperti WhatsApp." /></span>
        </p>
        <p className="mt-1 text-sm font-medium text-slate-900">{info.channel ?? "—"}</p>
        {info.external_number && <p className="font-mono text-xs text-slate-500">{info.external_number}</p>}
      </div>
      <div>
        <p className="text-xs text-slate-500">
          Gudang <span className="whitespace-nowrap">Pengirim <Hint text="Gudang yang menyiapkan pesanan dan stoknya dicadangkan." /></span>
        </p>
        <p className="mt-1 text-sm font-medium text-slate-900">
          {info.warehouse.code} · {info.warehouse.name}
        </p>
      </div>
      {info.outbound_purpose && (
        <div>
          <p className="text-xs text-slate-500">Tujuan Barang Keluar</p>
          <p className="mt-1 text-sm font-medium text-violet-700">{info.outbound_purpose}</p>
        </div>
      )}
      <div>
        <p className="text-xs text-slate-500">{order.is_outbound ? "Penerima" : "Pembeli"}</p>
        <p className="mt-1 text-sm font-medium text-slate-900">{info.customer_name}</p>
        {info.customer_phone && <p className="text-xs text-slate-500">{info.customer_phone}</p>}
      </div>
      <div className="sm:col-span-1 lg:col-span-2">
        <p className="text-xs text-slate-500">Alamat Kirim</p>
        <p className="mt-1 text-sm whitespace-pre-line text-slate-700">{info.shipping_address ?? "—"}</p>
      </div>
      {info.payment && (
        <div>
          <p className="text-xs text-slate-500">Pembayaran</p>
          <p className="mt-1 text-sm font-medium text-slate-900">{info.payment.method ?? "—"}</p>
          {info.payment.status && (
            <span className={clsx("mt-0.5 inline-flex items-center rounded-full px-2 py-0.5 text-xs", info.payment.status === "paid" ? "bg-emerald-50 text-emerald-700" : "bg-amber-50 text-amber-700")}>
              {info.payment.status_label}
            </span>
          )}
        </div>
      )}
      <div>
        <p className="text-xs text-slate-500">{info.delivery.self_pickup ? "Pengiriman" : "Kurir / Resi"}</p>
        {info.delivery.self_pickup ? (
          <p className="mt-1 flex items-center gap-1.5 text-sm font-medium text-slate-900">
            <HandRaisedIcon className="size-4 text-slate-400" /> Diambil Pembeli
          </p>
        ) : (
          <p className="mt-1 text-sm font-medium text-slate-900">
            {info.delivery.courier ?? "—"}
            {info.delivery.service ? ` · ${info.delivery.service}` : ""}
          </p>
        )}
        {info.delivery.tracking_number &&
          (info.delivery.tracking_url ? (
            <a href={info.delivery.tracking_url} target="_blank" rel="noreferrer" className="font-mono text-xs text-brand-600 hover:underline">
              {info.delivery.tracking_number}
            </a>
          ) : (
            <p className="font-mono text-xs text-slate-500">{info.delivery.tracking_number}</p>
          ))}
      </div>
      <div>
        <p className="text-xs text-slate-500">Dibuat oleh</p>
        <p className="mt-1 text-sm text-slate-700">
          {info.creator ?? "—"} · {info.created_at}
        </p>
      </div>
      <div>
        <p className="text-xs text-slate-500">
          <span className="whitespace-nowrap">Riwayat <Hint text="Waktu pesanan berpindah status di gudang." /></span>
        </p>
        <div className="mt-1 space-y-0.5 text-xs text-slate-600">
          {info.timeline.map((step) => (
            <p key={step.label}>
              {step.label} · {step.at}
            </p>
          ))}
          {info.timeline.length === 0 && <p className="text-slate-400">Belum diproses</p>}
        </div>
      </div>
      <div>
        <p className="text-xs text-slate-500">
          Mutasi <span className="whitespace-nowrap">Stok <Hint text="Dokumen Barang Keluar yang tercatat saat pesanan dikirim. Kosong berarti stok belum dikurangi." /></span>
        </p>
        {info.movement ? (
          info.movement.url ? (
            <a href={info.movement.url} className="mt-1 inline-block font-mono text-sm text-brand-600 hover:underline">
              {info.movement.number}
            </a>
          ) : (
            <p className="mt-1 font-mono text-sm text-slate-700">{info.movement.number}</p>
          )
        ) : (
          <p className="mt-1 text-sm text-slate-400">Stok keluar saat dikirim</p>
        )}
      </div>
      {info.notes && (
        <div className="sm:col-span-2 lg:col-span-4">
          <p className="text-xs text-slate-500">Catatan</p>
          <p className="mt-1 text-sm whitespace-pre-line text-slate-700">{info.notes}</p>
        </div>
      )}
    </div>
  );
}
