"use client";

import { useState } from "react";
import clsx from "clsx";
import type { OrderLine } from "@/lib/types";
import { num } from "@/lib/format";

const LIMIT = 3;

/** Ringkasan SKU yang dipesan (x-sales.order-lines): barang lepas, paket, SKU belum terhubung. */
export function OrderLines({ lines }: { lines: OrderLine[] }) {
  const [more, setMore] = useState(false);
  if (lines.length === 0) return <span className="text-slate-400">—</span>;

  const total = lines.reduce((sum, l) => sum + (l.qty ?? 0), 0);
  const hidden = Math.max(0, lines.length - LIMIT);
  const mapped = lines.filter((l) => l.tag !== "unmapped").length;

  return (
    <div className="w-48">
      <ul className="space-y-1">
        {lines.map((line, index) => (
          <li key={`${line.sku}-${index}`} className={clsx("flex items-baseline gap-2", index >= LIMIT && !more && "hidden")} title={line.sku + (line.name ? ` · ${line.name}` : "")}>
            <span className="min-w-0 flex-1 truncate">
              <span className={clsx("font-mono text-xs font-medium", line.tag === "unmapped" ? "text-amber-700" : "text-slate-900")}>{line.sku}</span>
              {line.tag === "paket" && <span className="ml-0.5 rounded bg-violet-50 px-1 text-[10px] font-medium text-violet-700">Paket</span>}
              {line.tag === "unmapped" && <span className="ml-0.5 rounded bg-amber-50 px-1 text-[10px] font-medium text-amber-700">Belum terhubung</span>}
            </span>
            {line.qty !== null && <span className="shrink-0 text-xs font-semibold text-slate-900 tabular-nums">×{num(line.qty)}</span>}
          </li>
        ))}
      </ul>
      {(hidden > 0 || mapped > 1) && (
        <p className="mt-1 flex items-center gap-2 text-[11px] text-slate-500">
          {hidden > 0 && (
            <>
              <button type="button" className="font-medium text-sky-700 hover:underline" onClick={() => setMore((v) => !v)}>
                {more ? "Sembunyikan" : `+${hidden} SKU lainnya`}
              </button>
              <span>·</span>
            </>
          )}
          <span>
            {mapped} SKU · {num(total)} barang
          </span>
        </p>
      )}
    </div>
  );
}
