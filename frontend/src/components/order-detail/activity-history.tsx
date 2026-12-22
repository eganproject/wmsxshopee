"use client";

import { useState } from "react";
import clsx from "clsx";
import { ChevronDownIcon, ClockIcon } from "@heroicons/react/24/outline";
import type { ActivityHistoryData } from "@/lib/types";
import { EventBadge } from "@/components/dashboard/event-badge";
import { Changes } from "@/components/activity/changes";

/** Riwayat perubahan di bawah halaman detail (x-activity.history). */
export function ActivityHistory({ history }: { history: ActivityHistoryData }) {
  const [open, setOpen] = useState<number | null>(null);

  return (
    <div className="card mt-6" data-testid="activity-history">
      <div className="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3">
        <h2 className="flex items-center gap-2 text-sm font-medium text-slate-900">
          <ClockIcon className="size-4 text-slate-500" /> Riwayat
        </h2>
        {history.more_url && (
          <a href={history.more_url} className="text-xs text-brand-600 hover:underline">
            Lihat semua
          </a>
        )}
      </div>
      {history.logs.length === 0 ? (
        <p className="px-5 py-6 text-center text-sm text-slate-500">Belum ada riwayat perubahan yang tercatat.</p>
      ) : (
        <ol className="divide-y divide-slate-100">
          {history.logs.map((log) => (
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
  );
}
