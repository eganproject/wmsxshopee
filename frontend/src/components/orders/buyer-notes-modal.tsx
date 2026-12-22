"use client";

import { useEffect, useState } from "react";
import { ArrowPathIcon, ChatBubbleLeftEllipsisIcon, XMarkIcon } from "@heroicons/react/24/outline";
import type { BuyerNotes } from "@/lib/types";
import { clientApi } from "@/lib/client-api";
import { num } from "@/lib/format";
import { MarketplaceLogo } from "@/components/ui/marketplace-logo";

/** Modal "Catatan Pembeli": nomor resi + catatan pesanan Dikonfirmasi yang punya catatan saja. */
export function BuyerNotesModal({ url, onClose }: { url: string | null; onClose: () => void }) {
  const [data, setData] = useState<BuyerNotes | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!url) return;
    let cancelled = false;
    clientApi<BuyerNotes>(url)
      .then((d) => !cancelled && setData(d))
      .catch(() => !cancelled && setError("Catatan gagal dimuat. Coba lagi."));
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && onClose();
    document.addEventListener("keydown", onKey);

    return () => {
      cancelled = true;
      document.removeEventListener("keydown", onKey);
    };
  }, [url, onClose]);

  if (!url) return null;

  return (
    <>
      <div className="fixed inset-0 z-[70] bg-black/40" aria-hidden="true" onClick={onClose} />
      <div className="fixed inset-0 z-[80] flex items-start justify-center overflow-y-auto p-4 sm:items-center" onClick={onClose}>
        <div role="dialog" aria-modal="true" aria-labelledby="buyer-notes-title" className="flex max-h-[90vh] w-full max-w-3xl flex-col rounded-xl border border-slate-200 bg-white shadow-xl" onClick={(e) => e.stopPropagation()}>
          <div className="flex items-start justify-between gap-4 border-b border-slate-100 px-5 py-4">
            <div>
              <h3 id="buyer-notes-title" className="flex items-center gap-2 text-base font-semibold text-slate-900">
                <ChatBubbleLeftEllipsisIcon className="size-5 text-slate-500" /> Catatan Pembeli
              </h3>
              <p className="mt-0.5 text-sm text-slate-500">Pesanan Dikonfirmasi yang punya catatan / pesan pembeli, sesuai filter yang sedang dipakai.</p>
            </div>
            <button type="button" className="btn-icon" title="Tutup (Esc)" onClick={onClose}>
              <XMarkIcon className="size-5" />
            </button>
          </div>
          <div className="min-h-0 flex-1 overflow-y-auto px-5 py-4">
            {!data && !error && (
              <p className="flex items-center gap-2 text-sm text-slate-500">
                <ArrowPathIcon className="size-4 animate-spin" /> Memuat catatan...
              </p>
            )}
            {error && <p className="text-sm text-rose-600">{error}</p>}
            {data && data.orders.length === 0 && (
              <p className="flex items-center gap-2 py-6 text-center text-sm text-slate-500" data-testid="buyer-notes-empty">
                <ChatBubbleLeftEllipsisIcon className="size-5 shrink-0 text-slate-400" /> Tidak ada pesanan dengan catatan pembeli pada tab dan filter yang sedang dipakai.
              </p>
            )}
            {data && data.orders.length > 0 && (
              <>
                <p className="mb-3 text-xs text-slate-500">
                  {num(data.total)} pesanan punya catatan. {data.total > data.orders.length && `Ditampilkan ${data.orders.length} pertama, persempit filter untuk melihat sisanya. `}
                  Pesanan tanpa catatan tidak ditampilkan.
                </p>
                <table className="min-w-full text-sm" data-testid="buyer-notes-table">
                  <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
                    <tr>
                      <th className="h-8 px-3 py-0 font-normal whitespace-nowrap">No. Resi</th>
                      <th className="h-8 px-3 py-0 font-normal">Catatan Pembeli</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {data.orders.map((order) => (
                      <tr key={order.id} className="align-top">
                        <td className="px-3 py-2 whitespace-nowrap">
                          {order.tracking_number ? (
                            <span className="font-mono font-medium text-slate-900 select-all">{order.tracking_number}</span>
                          ) : (
                            <span className="text-slate-400 italic" title="Resi belum ada, pengiriman belum diatur">
                              Belum ada resi
                            </span>
                          )}
                          <p className="mt-0.5 text-xs text-slate-500">
                            <a href={order.url} className="font-mono hover:text-brand-600 hover:underline">
                              {order.number}
                            </a>
                            {order.external_number && ` · ${order.external_number}`}
                          </p>
                          <p className="flex items-center gap-1 text-xs text-slate-500">
                            <MarketplaceLogo platform={order.platform} className="size-3" />
                            {order.channel}
                            {order.courier && ` · ${order.courier}`}
                          </p>
                        </td>
                        <td className="px-3 py-2 break-words whitespace-pre-line text-slate-800">{order.note}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </>
            )}
          </div>
        </div>
      </div>
    </>
  );
}
