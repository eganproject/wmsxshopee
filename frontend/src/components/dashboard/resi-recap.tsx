import clsx from "clsx";
import { GlowingEffect } from "@/components/ui/glowing-effect";
import type { Dashboard } from "@/lib/types";
import { num } from "@/lib/format";
import { ResiRangeForm } from "./resi-range-form";

type Resi = NonNullable<Dashboard["resi"]>;

function dateLabel(iso: string): string {
  const [y, m, d] = iso.split("-").map(Number);

  return new Date(y, m - 1, d).toLocaleDateString("id-ID", { day: "2-digit", month: "short", year: "numeric" });
}

export function ResiRecap({ resi, warehouseId }: { resi: Resi; warehouseId: number | null }) {
  const max = Math.max(1, ...resi.rows.flatMap((row) => row.days.map((day) => day.count)));

  return (
    <div className="card relative lg:col-span-3">
      <GlowingEffect />
      <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-3">
        <div>
          <h2 className="text-base font-semibold text-slate-900">Rekap Resi Harian per Ekspedisi</h2>
          <p className="text-xs text-slate-500">
            Pesanan kurir yang sudah diserahkan (status Dikirim), dihitung dari tanggal scan serah terima. Total{" "}
            <b className="font-medium text-slate-900 tabular-nums">{num(resi.total)}</b> resi.
          </p>
        </div>
        <ResiRangeForm from={resi.from} to={resi.to} warehouseId={warehouseId} />
      </div>
      {resi.rows.length === 0 ? (
        <p className="px-5 py-10 text-center text-sm text-slate-500">
          Belum ada resi yang dikirim pada {dateLabel(resi.from)}
          {resi.from !== resi.to ? ` s/d ${dateLabel(resi.to)}` : ""}.
        </p>
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-slate-100 text-xs text-slate-500">
                <th className="sticky left-0 bg-white px-5 py-2 text-left font-medium">Ekspedisi</th>
                {resi.days.map((day) => (
                  <th key={day.date} className={clsx("px-2 py-2 text-center font-medium whitespace-nowrap tabular-nums", day.today && "text-slate-900")}>
                    <span className="block">{day.dow}</span>
                    <span className="block font-normal">{day.label}</span>
                  </th>
                ))}
                <th className="px-5 py-2 text-right font-medium">Total</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {resi.rows.map((row) => (
                <tr key={row.courier_id ?? "none"} className="hover:bg-slate-50/60">
                  <td className="sticky left-0 bg-white px-5 py-2 whitespace-nowrap">
                    <span className="font-medium text-slate-900">{row.name}</span>
                    {row.code && <span className="ml-1 text-xs text-slate-500">{row.code}</span>}
                  </td>
                  {row.days.map((day, i) => (
                    <td key={resi.days[i].date} className="px-2 py-2 text-center tabular-nums">
                      {day.count ? (
                        <a
                          href={day.url ?? undefined}
                          className={clsx(
                            "inline-block min-w-8 rounded-md px-1.5 py-0.5 font-medium text-slate-900 hover:ring-1 hover:ring-slate-300",
                            day.count >= max * 0.66 ? "bg-emerald-100" : "bg-emerald-50",
                          )}
                        >
                          {num(day.count)}
                        </a>
                      ) : (
                        <span className="text-slate-300">–</span>
                      )}
                    </td>
                  ))}
                  <td className="px-5 py-2 text-right font-semibold text-slate-900 tabular-nums">
                    <a href={row.total_url} className="hover:text-brand-600">
                      {num(row.total)}
                    </a>
                  </td>
                </tr>
              ))}
            </tbody>
            <tfoot>
              <tr className="border-t border-slate-200 bg-slate-50/60 font-semibold text-slate-900">
                <td className="sticky left-0 bg-slate-50 px-5 py-2">Total per hari</td>
                {resi.day_totals.map((total, i) => (
                  <td key={resi.days[i].date} className="px-2 py-2 text-center tabular-nums">
                    {total ? num(total) : "–"}
                  </td>
                ))}
                <td className="px-5 py-2 text-right tabular-nums">{num(resi.total)}</td>
              </tr>
            </tfoot>
          </table>
        </div>
      )}
    </div>
  );
}
