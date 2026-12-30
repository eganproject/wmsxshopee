"use client";

import clsx from "clsx";
import {
  ArrowDownTrayIcon,
  BuildingStorefrontIcon,
  CheckBadgeIcon,
  ClipboardDocumentListIcon,
  DocumentTextIcon,
  ExclamationTriangleIcon,
  HandRaisedIcon,
  InformationCircleIcon,
  PrinterIcon,
  TruckIcon,
  XMarkIcon,
} from "@heroicons/react/24/outline";
import type { OrderList, OrderRow } from "@/lib/types";

export type BulkAction = { kind: "shipment"; method: string; label: string; ids: number[] } | { kind: "pick"; ids: number[] } | { kind: "qc"; ids: number[]; note: string };

type Props = {
  data: OrderList;
  selected: OrderRow[];
  csrfToken: string;
  qcNote: string;
  onQcNote: (value: string) => void;
  onAction: (action: BulkAction) => void;
  onClear: () => void;
};

/** Bar aksi massal mengambang di bawah layar selama ada pesanan yang dicentang. */
export function BulkBar({ data, selected, csrfToken, qcNote, onQcNote, onAction, onClear }: Props) {
  if (selected.length === 0) return null;

  const ids = (key: keyof OrderRow["bulk"]) => selected.filter((o) => o.bulk[key]).map((o) => o.id);
  const count = (key: keyof OrderRow["bulk"]) => ids(key).length;
  const arranged = count("arranged");
  const manual = count("manual");
  const other = selected.length - count("arrange") - arranged - manual;
  const skipped = [
    arranged ? `${arranged} sudah diatur pengirimannya` : null,
    manual ? `${manual} pesanan manual (atur dari halaman pesanan)` : null,
    other > 0 ? `${other} belum / tidak bisa diatur` : null,
  ]
    .filter(Boolean)
    .join(" · ");
  const exportUrl = `${data.urls.export}&ids=${selected.map((o) => o.id).join(",")}`;

  return (
    <div className="pointer-events-none fixed inset-x-0 bottom-4 z-40 flex justify-center px-4 lg:left-60 lg:collapsed:left-14" role="region" aria-label="Aksi untuk pesanan terpilih">
      <div className="pointer-events-auto w-full max-w-5xl rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm shadow-xl shadow-slate-900/10">
        <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
          <span className="flex items-center gap-2 text-slate-600">
            <span className="flex h-6 min-w-6 items-center justify-center rounded-full bg-slate-900 px-1.5 text-xs font-semibold text-white">{selected.length}</span>
            pesanan dipilih
          </span>
          <span className="hidden h-5 w-px bg-slate-200 sm:block" />
          <div className="flex flex-wrap items-center gap-2">
            {count("arrange") > 0 &&
              data.options.shipping_methods.map((method) => (
                <button key={method.value} type="button" className="btn-secondary" onClick={() => onAction({ kind: "shipment", method: method.value, label: method.label, ids: ids("arrange") })}>
                  {method.value === "pickup" ? <TruckIcon className="size-5" /> : <BuildingStorefrontIcon className="size-5" />} Atur {method.label}{" "}
                  <span className="text-slate-500">({count("arrange")})</span>
                </button>
              ))}
            {count("label") > 0 && (
              <form method="POST" action={data.urls.labels} target="_blank">
                <input type="hidden" name="_token" value={csrfToken} />
                {ids("label").map((id) => (
                  <input key={id} type="hidden" name="orders[]" value={id} />
                ))}
                <button type="submit" className="btn-primary">
                  <PrinterIcon className="size-5" /> Cetak Resi <span className="opacity-75">({count("label")})</span>
                </button>
              </form>
            )}
            {count("reprint") > 0 && (
              <span className="flex items-center gap-1 text-xs text-amber-700" title="Label resi pesanan ini sudah pernah dicetak. Pastikan tidak dicetak dobel.">
                <ExclamationTriangleIcon className="size-4" /> {count("reprint")} sudah pernah dicetak
              </span>
            )}
            {count("picklist") > 0 && (
              <form
                method="GET"
                action={data.urls.pick_list_bulk}
                target="_blank"
                title="Satu picking list untuk semua pesanan yang dicentang: urut zona → rak → level → posisi, total qty per SKU per bin"
              >
                {ids("picklist").map((id) => (
                  <input key={id} type="hidden" name="orders[]" value={id} />
                ))}
                <button type="submit" className="btn-secondary">
                  <ClipboardDocumentListIcon className="size-5" /> Picking List Gabungan <span className="text-slate-500">({count("picklist")})</span>
                </button>
              </form>
            )}
            {count("invoice") > 0 && (
              <form
                method="GET"
                action={data.urls.invoice}
                target="_blank"
                title="Nota penjualan (A5) untuk pesanan manual yang dicentang; barang keluar manual dicetak sebagai surat jalan. Pesanan Shopee / TikTok dilewati."
              >
                {ids("invoice").map((id) => (
                  <input key={id} type="hidden" name="orders[]" value={id} />
                ))}
                <button type="submit" className="btn-secondary" data-testid="bulk-invoice">
                  <DocumentTextIcon className="size-5" /> Cetak Nota <span className="text-slate-500">({count("invoice")})</span>
                </button>
              </form>
            )}
            {count("pick") > 0 && (
              <button type="button" className="btn-secondary" onClick={() => onAction({ kind: "pick", ids: ids("pick") })}>
                <HandRaisedIcon className="size-5" /> Tandai Sedang Diambil <span className="text-slate-500">({count("pick")})</span>
              </button>
            )}
            {data.can.skip_scan && count("qc") > 0 && (
              <div className="flex flex-wrap items-center gap-2" data-testid="qc-skip-bulk">
                <input
                  value={qcNote}
                  onChange={(e) => onQcNote(e.target.value)}
                  maxLength={255}
                  className="form-input w-56"
                  placeholder="Catatan, cth. SPX Instant, barang & bin sesuai"
                  aria-label="Catatan pengecekan"
                />
                <button type="button" className="btn-secondary border-amber-300 text-amber-800" onClick={() => onAction({ kind: "qc", ids: ids("qc"), note: qcNote })}>
                  <CheckBadgeIcon className="size-5" /> Tandai Sudah Dicek <span className="text-slate-500">({count("qc")})</span>
                </button>
              </div>
            )}
            <a href={exportUrl} className="btn-secondary" title="Unduh Excel untuk pesanan yang dicentang saja">
              <ArrowDownTrayIcon className="size-5" /> Ekspor Excel <span className="text-slate-500">({selected.length})</span>
            </a>
          </div>
          <button type="button" className="btn-secondary ml-auto" title="Batal pilih (Esc)" onClick={onClear}>
            <XMarkIcon className="size-5" /> Batal
          </button>
        </div>
        {skipped && (
          <p className={clsx("mt-2 flex items-center gap-1 border-t border-slate-100 pt-2 text-xs text-slate-500")}>
            <InformationCircleIcon className="size-4 shrink-0" /> <span>Dilewati: {skipped}</span>
          </p>
        )}
      </div>
    </div>
  );
}
