"use client";

import Link from "next/link";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { BoltIcon, CheckCircleIcon, FunnelIcon, MagnifyingGlassIcon, XMarkIcon } from "@heroicons/react/24/outline";
import type { PerformancePage } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { ListFooter } from "@/components/master/list-tools";
import { SettingsPageHead } from "./settings-shared";

export const PERFORMANCE_PATH = "/pengaturan/performa";

/** Performa Halaman (padanan admin/performance/index.blade.php). */
export function PerformanceView({ data }: { data: PerformancePage }) {
  const router = useRouter();
  const { query, summary } = data;
  const path = PERFORMANCE_PATH;
  const href = (overrides: Record<string, string | null>) => path + withQuery(query, overrides, ["slow_page"]);

  return (
    <>
      <SettingsPageHead
        title="Performa Halaman"
        description="Berapa lama tiap halaman diproses server, berapa query yang dijalankan, dan request mana yang lambat. Dicatat otomatis dari pemakaian sehari-hari."
        icon={BoltIcon}
      />

      {!summary.enabled && (
        <div className="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
          Pencatatan sedang dimatikan (<code>PERF_TIMING=false</code> di <code>.env</code>). Angka di bawah adalah data lama.
        </div>
      )}

      <form
        method="GET"
        className="mb-4 flex flex-wrap items-center gap-2"
        onSubmit={(e) => {
          e.preventDefault();
          const form = new FormData(e.currentTarget);
          router.push(href({ route: String(form.get("route") ?? "") || null }));
        }}
      >
        <div className="inline-flex rounded-lg border border-slate-200 bg-white p-0.5" role="group" aria-label="Rentang hari">
          {data.periods.map((period) => (
            <Link
              key={period}
              href={href({ days: String(period) })}
              className={clsx("rounded-md px-3 py-1.5 text-sm", data.days === period ? "bg-slate-900 text-white" : "text-slate-600 hover:bg-slate-50")}
              data-testid={`days-${period}`}
            >
              {period} hari
            </Link>
          ))}
        </div>
        <div className="relative">
          <MagnifyingGlassIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
          <input type="search" name="route" defaultValue={data.route} placeholder="Cari nama route, mis. sales.orders" className="form-input w-64 pl-8" />
        </div>
        <button type="submit" className="btn-secondary">
          <FunnelIcon className="size-5" /> Filter
        </button>
        {data.route !== "" && (
          <Link href={path + withQuery({}, { days: String(data.days) })} className="btn-icon" title="Reset filter">
            <XMarkIcon className="size-5" />
          </Link>
        )}
      </form>

      <div className="mb-6 grid gap-3 sm:grid-cols-3" data-testid="perf-summary">
        <div className="card p-4">
          <p className="text-xs text-slate-500 uppercase">Request dicatat</p>
          <p className="mt-1 text-2xl font-semibold text-slate-900 tabular-nums">{num(summary.hits)}</p>
          <p className="text-xs text-slate-500">{data.days} hari terakhir, setelah login</p>
        </div>
        <div className="card p-4">
          <p className="text-xs text-slate-500 uppercase">Rata-rata waktu server</p>
          <p className="mt-1 text-2xl font-semibold text-slate-900 tabular-nums">
            {num(summary.avg_ms)} <span className="text-sm font-normal text-slate-500">ms</span>
          </p>
          <p className="text-xs text-slate-500">belum termasuk waktu jaringan & render di browser</p>
        </div>
        <div className="card p-4">
          <p className="text-xs text-slate-500 uppercase">Request lambat</p>
          <p className={clsx("mt-1 text-2xl font-semibold tabular-nums", summary.slow_hits ? "text-amber-600" : "text-slate-900")}>{num(summary.slow_hits)}</p>
          <p className="text-xs text-slate-500">
            lebih dari {num(summary.slow_ms)} ms (<code>PERF_SLOW_MS</code>)
          </p>
        </div>
      </div>

      <div className="card mb-6">
        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
          <h2 className="text-sm font-medium text-slate-900">Per halaman</h2>
          <div className="flex flex-wrap items-center gap-1 text-xs text-slate-500">
            Urutkan:
            {data.sorts.map((s) => (
              <Link key={s.value} href={href({ sort: s.value })} className={clsx("rounded px-2 py-0.5", data.sort === s.value ? "bg-slate-900 text-white" : "hover:bg-slate-100")}>
                {s.label}
              </Link>
            ))}
          </div>
        </div>
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className="h-8 px-4 py-0 font-normal">Halaman (route)</th>
                <th className="h-8 px-4 py-0 text-right font-normal">Jumlah</th>
                <th className="h-8 px-4 py-0 text-right font-normal">
                  <span className="whitespace-nowrap">
                    Rata-rata <Hint text="Rata-rata waktu server memproses request ini, dalam milidetik." />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 text-right font-normal">Terlama</th>
                <th className="h-8 px-4 py-0 text-right font-normal">
                  <span className="whitespace-nowrap">
                    Total <Hint text="Jumlah × rata-rata: halaman dengan total terbesar paling banyak memakan waktu server, walau per request tidak lambat." />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 text-right font-normal">
                  <span className="whitespace-nowrap">
                    Query <Hint text="Rata-rata jumlah query database per request dan rata-rata waktu yang dihabiskan di database." />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 text-right font-normal">Lambat</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {data.stats.length === 0 ? (
                <EmptyState
                  colSpan={7}
                  icon={BoltIcon}
                  title="Belum ada data"
                  description="Angka muncul setelah halaman dibuka beberapa kali. Pencatatan berjalan otomatis untuk semua pengguna yang login."
                />
              ) : (
                data.stats.map((row) => (
                  <tr key={row.route} className="hover:bg-slate-50/60" data-testid="perf-stat">
                    <td className="px-4 py-2">
                      <Link href={path + withQuery({}, { days: String(data.days), route: row.route })} className="font-mono text-xs text-slate-900 hover:text-brand-600 hover:underline">
                        {row.route}
                      </Link>
                      {row.uri && <p className="text-xs text-slate-400">/{row.uri}</p>}
                    </td>
                    <td className="px-4 py-2 text-right tabular-nums">{num(row.hits)}</td>
                    <td className={clsx("px-4 py-2 text-right tabular-nums", row.avg_ms >= summary.slow_ms && "font-medium text-amber-600")}>{num(row.avg_ms)} ms</td>
                    <td className="px-4 py-2 text-right tabular-nums text-slate-600">{num(row.max_ms)} ms</td>
                    <td className="px-4 py-2 text-right tabular-nums text-slate-600">{(row.total_ms / 1000).toLocaleString("id-ID", { minimumFractionDigits: 1, maximumFractionDigits: 1 })} dtk</td>
                    <td className="px-4 py-2 text-right tabular-nums text-slate-600 whitespace-nowrap">
                      {row.avg_queries} <span className="text-xs text-slate-400">({row.avg_db_ms} ms)</span>
                    </td>
                    <td className={clsx("px-4 py-2 text-right tabular-nums", row.slow_hits ? "text-amber-600" : "text-slate-400")}>{row.slow_hits}</td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>

      <div className="card">
        <div className="border-b border-slate-100 px-4 py-3">
          <h2 className="text-sm font-medium text-slate-900">Request lambat terakhir</h2>
          <p className="text-xs text-slate-500">Lengkap dengan URL-nya, supaya filter atau halaman yang bermasalah bisa dicoba ulang.</p>
        </div>
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className="h-8 px-4 py-0 font-normal">Waktu</th>
                <th className="h-8 px-4 py-0 font-normal">Request</th>
                <th className="h-8 px-4 py-0 font-normal">User</th>
                <th className="h-8 px-4 py-0 text-right font-normal">Lama</th>
                <th className="h-8 px-4 py-0 text-right font-normal">Query</th>
                <th className="h-8 px-4 py-0 text-right font-normal">Memori</th>
                <th className="h-8 px-4 py-0 text-right font-normal">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {data.slow.length === 0 ? (
                <EmptyState
                  colSpan={7}
                  icon={CheckCircleIcon}
                  title="Tidak ada request lambat"
                  description={`Belum ada request yang melewati ${num(summary.slow_ms)} ms dalam ${data.days} hari terakhir.`}
                />
              ) : (
                data.slow.map((item) => (
                  <tr key={item.id} className="hover:bg-slate-50/60" data-testid="slow-request">
                    <td className="px-4 py-2 whitespace-nowrap">
                      <p className="text-slate-900">{item.date}</p>
                      <p className="text-xs text-slate-500 tabular-nums">{item.time}</p>
                    </td>
                    <td className="px-4 py-2">
                      <p className="font-mono text-xs text-slate-900">
                        {item.method} {item.route}
                      </p>
                      <a href={item.url} className="block max-w-xl truncate text-xs text-slate-500 hover:text-brand-600 hover:underline" title={item.url}>
                        {item.url}
                      </a>
                    </td>
                    <td className="px-4 py-2 whitespace-nowrap text-slate-700">{item.user ?? "—"}</td>
                    <td className="px-4 py-2 text-right font-medium text-amber-600 tabular-nums whitespace-nowrap">{num(item.duration_ms)} ms</td>
                    <td className="px-4 py-2 text-right tabular-nums text-slate-600 whitespace-nowrap">
                      {item.query_count} <span className="text-xs text-slate-400">({item.db_ms} ms)</span>
                    </td>
                    <td className="px-4 py-2 text-right tabular-nums text-slate-600">{item.memory_mb} MB</td>
                    <td className="px-4 py-2 text-right tabular-nums text-slate-600">{item.status_code}</td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
        {data.slow_pagination.last_page > 1 && (
          <ListFooter>
            <Pagination
              {...data.slow_pagination}
              current={data.slow_pagination.current_page}
              last={data.slow_pagination.last_page}
              href={(p) => `${path}${withQuery(query, { slow_page: p > 1 ? String(p) : null })}`}
            />
          </ListFooter>
        )}
      </div>
    </>
  );
}
