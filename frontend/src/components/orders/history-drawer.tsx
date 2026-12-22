"use client";

import { useEffect, useState } from "react";
import clsx from "clsx";
import { ArrowPathIcon, ChevronDownIcon, ClockIcon, XMarkIcon } from "@heroicons/react/24/outline";
import type { OrderHistory } from "@/lib/types";
import { clientApi } from "@/lib/client-api";
import { EventBadge } from "@/components/dashboard/event-badge";

/** Panel samping "Riwayat Operasi" satu pesanan tanpa membuka halaman detail. */
export function HistoryDrawer({ url, number, onClose }: { url: string | null; number: string; onClose: () => void }) {
  const [data, setData] = useState<OrderHistory | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [open, setOpen] = useState<number | null>(null);

  useEffect(() => {
    if (!url) return;
    let cancelled = false;
    clientApi<OrderHistory>(url)
      .then((d) => !cancelled && setData(d))
      .catch(() => !cancelled && setError("Riwayat gagal dimuat. Coba lagi."));
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && onClose();
    document.addEventListener("keydown", onKey);

    return () => {
      cancelled = true;
      document.removeEventListener("keydown", onKey);
    };
  }, [url, onClose]);

  if (!url) return null;
  const loading = !data && !error;

  return (
    <>
      <div className="fixed inset-0 z-50 bg-slate-900/30" onClick={onClose} aria-hidden="true" />
      <aside role="dialog" aria-modal="true" aria-label="Riwayat operasi" className="fixed inset-y-0 right-0 z-50 flex w-full max-w-xl flex-col border-l border-slate-200 bg-white shadow-xl">
        <div className="flex items-center justify-between border-b border-slate-100 px-5 py-3">
          <h2 className="flex items-center gap-2 text-sm font-medium text-slate-900">
            <ClockIcon className="size-4 text-slate-500" /> Riwayat Operasi <span className="font-mono text-slate-500">{number}</span>
          </h2>
          <button type="button" className="btn-icon" title="Tutup (Esc)" onClick={onClose}>
            <XMarkIcon className="size-5" />
          </button>
        </div>
        <div className="flex-1 overflow-y-auto p-5">
          {loading && (
            <p className="flex items-center gap-2 text-sm text-slate-500">
              <ArrowPathIcon className="size-4 animate-spin" /> Memuat riwayat...
            </p>
          )}
          {error && <p className="text-sm text-rose-600">{error}</p>}
          {data && (
            <div className="space-y-3">
              <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                <div>
                  <p className="font-mono font-medium text-slate-900">{data.order.number}</p>
                  <p className="text-xs text-slate-500">
                    {data.order.channel}
                    {data.order.external_number ? ` · ${data.order.external_number}` : ""}
                  </p>
                </div>
                <a href={data.order.url} className="text-xs font-medium text-brand-600 hover:underline">
                  Buka detail pesanan
                </a>
              </div>
              {data.order.synced_at && (
                <p className="flex items-center gap-1.5 text-xs text-slate-500">
                  <ArrowPathIcon className="size-3.5" /> Terakhir sinkron dari marketplace {data.order.synced_at}
                </p>
              )}
              <div className="card">
                <div className="flex items-center gap-2 border-b border-slate-100 px-5 py-3 text-sm font-medium text-slate-900">
                  <ClockIcon className="size-4 text-slate-500" /> Riwayat
                </div>
                {data.logs.length === 0 ? (
                  <p className="px-5 py-6 text-center text-sm text-slate-500">Belum ada riwayat perubahan yang tercatat.</p>
                ) : (
                  <ol className="divide-y divide-slate-100">
                    {data.logs.map((log) => (
                      <li key={log.id} className="px-5 py-3">
                        <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                          <EventBadge event={log.event} label={log.event_label} />
                          <p className="min-w-0 flex-1 text-sm text-slate-700">{log.description}</p>
                          <p className="text-xs whitespace-nowrap text-slate-500" title={log.at_full}>
                            {log.user} · {log.at}
                          </p>
                          {log.changes.length > 0 && (
                            <button type="button" className="btn-icon" onClick={() => setOpen(open === log.id ? null : log.id)} aria-expanded={open === log.id} title="Lihat perubahan">
                              <ChevronDownIcon className={clsx("size-4 transition", open === log.id && "rotate-180")} />
                            </button>
                          )}
                        </div>
                        {open === log.id && log.changes.length > 0 && <Changes log={log} />}
                      </li>
                    ))}
                  </ol>
                )}
              </div>
            </div>
          )}
        </div>
      </aside>
    </>
  );
}

function format(value: unknown): string {
  if (value === null || value === undefined || value === "") return "—";
  if (typeof value === "boolean") return value ? "Ya" : "Tidak";

  return String(value);
}

/** Tabel nilai sebelum → sesudah (x-activity.changes). */
function Changes({ log }: { log: OrderHistory["logs"][number] }) {
  const isCreate = log.event === "created";
  const isDelete = log.event === "deleted";

  return (
    <div className="mt-2 overflow-x-auto rounded-lg ring-1 ring-slate-200">
      <table className="min-w-full text-[13px]">
        <thead className="bg-slate-50 text-left text-xs text-slate-500">
          <tr>
            <th className="h-7 w-44 px-3 py-0 font-normal">Kolom</th>
            {!isCreate && <th className="h-7 px-3 py-0 font-normal">{isDelete ? "Nilai terakhir" : "Sebelum"}</th>}
            {!isDelete && <th className="h-7 px-3 py-0 font-normal">{isCreate ? "Nilai" : "Sesudah"}</th>}
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100 bg-white align-top">
          {log.changes.map((change) => {
            const isList = Array.isArray(change.old) || Array.isArray(change.new);
            const oldList = (Array.isArray(change.old) ? change.old : []) as string[];
            const newList = (Array.isArray(change.new) ? change.new : []) as string[];

            return (
              <tr key={change.field}>
                <td className="px-3 py-1.5 text-slate-500">{change.field}</td>
                {isList ? (
                  <>
                    {!isCreate && (
                      <td className="px-3 py-1.5">
                        {oldList.length === 0 ? <span className="text-slate-400">—</span> : oldList.map((line, i) => (
                          <p key={i} className={clsx("font-mono text-xs", !isDelete && !newList.includes(line) ? "text-rose-600 line-through decoration-rose-300" : "text-slate-600")}>
                            {line}
                          </p>
                        ))}
                      </td>
                    )}
                    {!isDelete && (
                      <td className="px-3 py-1.5">
                        {newList.length === 0 ? <span className="text-slate-400">—</span> : newList.map((line, i) => (
                          <p key={i} className={clsx("font-mono text-xs", !isCreate && !oldList.includes(line) ? "text-emerald-700" : "text-slate-600")}>
                            {line}
                          </p>
                        ))}
                      </td>
                    )}
                  </>
                ) : (
                  <>
                    {!isCreate && <td className={clsx("px-3 py-1.5 whitespace-pre-line", isDelete ? "text-slate-700" : "text-rose-600")}>{format(change.old)}</td>}
                    {!isDelete && <td className={clsx("px-3 py-1.5 whitespace-pre-line", isCreate ? "text-slate-700" : "text-emerald-700")}>{format(change.new)}</td>}
                  </>
                )}
              </tr>
            );
          })}
        </tbody>
      </table>
    </div>
  );
}
