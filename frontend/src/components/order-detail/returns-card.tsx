import clsx from "clsx";
import { ArrowUturnLeftIcon, CheckCircleIcon, DocumentIcon } from "@heroicons/react/24/outline";
import type { OrderDetail } from "@/lib/types";

/** Daftar retur dari pesanan ini. */
export function ReturnsCard({ returns }: { returns: OrderDetail["returns"] }) {
  return (
    <div className="card mt-6" data-testid="returns-card">
      <div className="border-b border-slate-100 px-5 py-3">
        <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
          <ArrowUturnLeftIcon className="size-5 text-slate-400" /> Retur
        </h2>
      </div>
      <div className="divide-y divide-slate-100">
        {returns.map((row) => {
          const body = (
            <>
              <span className="flex items-center gap-3">
                <span className="font-mono font-medium text-slate-900">{row.number}</span>
                <span className="text-slate-500">{row.date}</span>
                <span className="text-slate-600">
                  layak jual {row.good} · rusak {row.damaged}
                  {row.missing ? ` · hilang ${row.missing}` : ""}
                </span>
              </span>
              <span
                className={clsx(
                  "inline-flex cursor-help items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap",
                  row.status === "draft" ? "bg-slate-100 text-slate-600" : "bg-emerald-50 text-emerald-700",
                )}
                title={row.status_hint}
              >
                {row.status === "draft" ? <DocumentIcon className="size-3.5" /> : <CheckCircleIcon className="size-3.5" />} {row.status_label}
              </span>
            </>
          );
          const className = clsx("flex items-center justify-between gap-3 px-5 py-2.5 text-sm", row.url && "hover:bg-slate-50/60");

          return row.url ? (
            <a key={row.id} href={row.url} className={className}>
              {body}
            </a>
          ) : (
            <div key={row.id} className={className}>
              {body}
            </div>
          );
        })}
      </div>
    </div>
  );
}
