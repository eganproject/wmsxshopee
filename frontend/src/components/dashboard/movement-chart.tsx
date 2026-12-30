import clsx from "clsx";
import { GlowingEffect } from "@/components/ui/glowing-effect";
import type { Dashboard } from "@/lib/types";
import { num } from "@/lib/format";

type Chart = NonNullable<Dashboard["chart"]>;

export function MovementChart({ chart }: { chart: Chart }) {
  const height = (value: number) => (value ? Math.max(2, Math.round((value / chart.max) * 1000) / 10) : 0);

  return (
    <div className="card relative flex flex-col lg:col-span-2">
      <GlowingEffect />
      <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-3">
        <h2 className="text-base font-semibold text-slate-900">Pergerakan Barang 14 Hari</h2>
        <div className="flex items-center gap-4 text-xs text-slate-500">
          <span className="flex items-center gap-1.5">
            <span className="size-2.5 rounded-sm bg-emerald-600" /> Masuk <b className="font-medium text-slate-900 tabular-nums">{num(chart.in)}</b>
          </span>
          <span className="flex items-center gap-1.5">
            <span className="size-2.5 rounded-sm bg-rose-600" /> Keluar <b className="font-medium text-slate-900 tabular-nums">{num(chart.out)}</b>
          </span>
        </div>
      </div>
      <div className="px-5 pt-5 pb-3">
        <div className="flex h-48 items-end gap-1 border-b border-slate-200 sm:gap-2">
          {chart.days.map((day) => (
            <div key={day.date} className="group relative flex h-full flex-1 items-end justify-center gap-px sm:gap-0.5">
              <div className="w-1/2 max-w-3 rounded-t-sm bg-emerald-600" style={{ height: `${height(day.in)}%` }} />
              <div className="w-1/2 max-w-3 rounded-t-sm bg-rose-600" style={{ height: `${height(day.out)}%` }} />
              <div className="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 rounded-md border border-slate-200 bg-white px-2.5 py-1.5 text-xs whitespace-nowrap shadow-sm group-hover:block">
                <p className="font-medium text-slate-900">{day.label}</p>
                <p className="text-slate-500">
                  Masuk <span className="text-slate-900 tabular-nums">{num(day.in)}</span> · Keluar{" "}
                  <span className="text-slate-900 tabular-nums">{num(day.out)}</span>
                </p>
              </div>
            </div>
          ))}
        </div>
        <div className="mt-1.5 flex gap-1 text-center text-[11px] text-slate-400 sm:gap-2">
          {chart.days.map((day, i) => (
            <span
              key={day.date}
              className={clsx("flex-1 tabular-nums", day.today && "font-medium text-slate-700", i % 2 === 1 && "max-sm:invisible")}
            >
              {day.date.slice(8, 10)}/{day.date.slice(5, 7)}
            </span>
          ))}
        </div>
      </div>
      <div className="mt-auto flex justify-end border-t border-slate-100 px-5 py-2.5">
        <a href={chart.url} className="text-sm text-slate-600 hover:text-slate-900">
          {chart.url_label}
        </a>
      </div>
    </div>
  );
}
