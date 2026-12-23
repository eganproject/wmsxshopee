"use client";

import clsx from "clsx";
import type { OrderHistory } from "@/lib/types";

export type HistoryLog = OrderHistory["logs"][number];

function format(value: unknown): string {
  if (value === null || value === undefined || value === "") return "—";
  if (typeof value === "boolean") return value ? "Ya" : "Tidak";

  return String(value);
}

/** Tabel nilai sebelum → sesudah (x-activity.changes). */
export function Changes({ log }: { log: Pick<HistoryLog, "event" | "changes"> }) {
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
                        {oldList.length === 0 ? (
                          <span className="text-slate-400">—</span>
                        ) : (
                          oldList.map((line, i) => (
                            <p key={i} className={clsx("font-mono text-xs", !isDelete && !newList.includes(line) ? "text-rose-600 line-through decoration-rose-300" : "text-slate-600")}>
                              {line}
                            </p>
                          ))
                        )}
                      </td>
                    )}
                    {!isDelete && (
                      <td className="px-3 py-1.5">
                        {newList.length === 0 ? (
                          <span className="text-slate-400">—</span>
                        ) : (
                          newList.map((line, i) => (
                            <p key={i} className={clsx("font-mono text-xs", !isCreate && !oldList.includes(line) ? "text-emerald-700" : "text-slate-600")}>
                              {line}
                            </p>
                          ))
                        )}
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
