"use client";

import { useState } from "react";
import Link from "next/link";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { ChevronDownIcon, ClockIcon, FunnelIcon, MagnifyingGlassIcon, XMarkIcon } from "@heroicons/react/24/outline";
import type { ActivityLogsPage, ActivityRow } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { AppLink } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { Icon } from "@/components/icon";
import { Changes } from "@/components/activity/changes";
import { ListFooter } from "@/components/master/list-tools";
import { SettingsPageHead } from "./settings-shared";
import { SelectInput } from "@/components/ui/select-input";
import { DateInput } from "@/components/ui/date-input";

export const ACTIVITY_PATH = "/pengaturan/aktivitas";

const EVENT_CLASS: Record<string, string> = {
  created: "bg-emerald-50 text-emerald-700",
  updated: "bg-sky-50 text-sky-700",
  deleted: "bg-rose-50 text-rose-700",
  status: "bg-violet-50 text-violet-700",
  login_failed: "bg-amber-50 text-amber-700",
};

const EVENT_ICON: Record<string, string> = {
  created: "plus-circle",
  updated: "pencil-square",
  deleted: "trash",
  status: "arrow-path",
  login: "arrow-right-end-on-rectangle",
  logout: "arrow-left-start-on-rectangle",
  login_failed: "exclamation-triangle",
};

/** Penanda jenis aktivitas (padanan x-activity.event-badge). */
export function EventBadge({ event, label }: { event: string; label: string }) {
  return (
    <span className={clsx("inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap", EVENT_CLASS[event] ?? "bg-slate-100 text-slate-600")}>
      <Icon name={EVENT_ICON[event] ?? "bolt"} className="size-3.5" /> {label}
    </span>
  );
}

/** Log Aktivitas (padanan admin/activity/index.blade.php). */
export function ActivityView({ data }: { data: ActivityLogsPage }) {
  const router = useRouter();
  const { query } = data;
  const path = ACTIVITY_PATH;
  const go = (overrides: Record<string, string | null>) => router.push(path + withQuery(query, overrides, ["page"]));

  return (
    <>
      <SettingsPageHead title="Log Aktivitas" description="Siapa mengubah apa dan kapan, lengkap dengan nilai sebelum dan sesudah." icon={ClockIcon} />
      <div className="card">
        <form
          method="GET"
          className="space-y-3 border-b border-slate-100 p-4"
          onSubmit={(e) => {
            e.preventDefault();
            const form = new FormData(e.currentTarget);
            const val = (k: string) => String(form.get(k) ?? "") || null;
            go({ search: val("search"), user: val("user"), module: val("module"), event: val("event"), from: val("from"), to: val("to") });
          }}
        >
          <div className="flex gap-2">
            <div className="relative flex-1">
              <MagnifyingGlassIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
              <input type="search" name="search" defaultValue={query.search ?? ""} placeholder="Cari no. dokumen, kode, nama atau IP..." className="form-input pl-8" />
            </div>
            <button type="submit" className="btn-secondary">
              <FunnelIcon className="size-5" /> Filter
            </button>
            {data.filtered && (
              <Link href={path} className="btn-icon" title="Reset filter">
                <XMarkIcon className="size-5" />
              </Link>
            )}
          </div>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <SelectInput name="user" defaultValue={query.user ?? ""} className="form-input" aria-label="User" onChange={(e) => go({ user: e.target.value || null })}>
              <option value="">Semua user</option>
              {data.users.map((o) => (
                <option key={o.value} value={o.value}>
                  {o.label}
                </option>
              ))}
            </SelectInput>
            <SelectInput name="module" defaultValue={query.module ?? ""} className="form-input" aria-label="Modul" onChange={(e) => go({ module: e.target.value || null })}>
              <option value="">Semua modul</option>
              {data.modules.map((o) => (
                <option key={o.value} value={o.value}>
                  {o.label}
                </option>
              ))}
            </SelectInput>
            <SelectInput name="event" defaultValue={query.event ?? ""} className="form-input" aria-label="Aktivitas" onChange={(e) => go({ event: e.target.value || null })}>
              <option value="">Semua aktivitas</option>
              {data.events.map((o) => (
                <option key={o.value} value={o.value}>
                  {o.label}
                </option>
              ))}
            </SelectInput>
            <DateInput type="date" name="from" defaultValue={query.from ?? ""} className="form-input" title="Dari tanggal" aria-label="Dari tanggal" />
            <DateInput type="date" name="to" defaultValue={query.to ?? ""} className="form-input" title="Sampai tanggal" aria-label="Sampai tanggal" />
          </div>
        </form>

        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className="h-8 px-4 py-0 font-normal">Waktu</th>
                <th className="h-8 px-4 py-0 font-normal">User</th>
                <th className="h-8 px-4 py-0 font-normal">
                  <span className="whitespace-nowrap">
                    Modul <Hint text="Bagian aplikasi tempat aktivitas terjadi, misalnya Produk, Pesanan atau User." />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 font-normal">
                  <span className="whitespace-nowrap">
                    Aktivitas <Hint text="Jenis aksi (dibuat, diubah, dihapus, ubah status, login) dan data yang terkena. Klik panah di kanan untuk melihat nilai sebelum dan sesudah." />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 font-normal">
                  <span className="whitespace-nowrap">
                    IP <Hint text="Alamat IP perangkat yang dipakai. Arahkan kursor ke IP untuk melihat browser / perangkatnya." />
                  </span>
                </th>
                <th className="h-8 w-10 px-4 py-0"></th>
              </tr>
            </thead>
            {data.rows.length === 0 ? (
              <tbody>
                <EmptyState
                  colSpan={6}
                  icon={ClockIcon}
                  title={data.filtered ? "Tidak ada hasil yang cocok" : "Belum ada aktivitas"}
                  description={data.filtered ? "Ubah kata kunci atau filter." : "Aktivitas akan tercatat otomatis saat user login atau mengubah data."}
                />
              </tbody>
            ) : (
              data.rows.map((row) => <LogRows key={row.id} row={row} />)
            )}
          </table>
        </div>

        {data.pagination.last_page > 1 && (
          <ListFooter>
            <Pagination {...data.pagination} current={data.pagination.current_page} last={data.pagination.last_page} href={(p) => `${path}${withQuery(query, { page: p > 1 ? String(p) : null })}`} />
          </ListFooter>
        )}
      </div>
    </>
  );
}

function LogRows({ row }: { row: ActivityRow }) {
  const [open, setOpen] = useState(false);
  const hasDiff = row.changes.length > 0;

  return (
    <tbody className="border-t border-slate-100" data-testid="activity-row">
      <tr className="hover:bg-slate-50/60">
        <td className="px-4 py-2.5 whitespace-nowrap">
          <p className="text-slate-900">{row.date}</p>
          <p className="text-xs text-slate-500 tabular-nums">{row.time}</p>
        </td>
        <td className="px-4 py-2.5 whitespace-nowrap text-slate-700">
          {row.user}
          {row.username && <p className="text-xs text-slate-400">{row.username}</p>}
        </td>
        <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">{row.module}</td>
        <td className="px-4 py-2.5">
          <div className="flex flex-wrap items-center gap-2">
            <EventBadge event={row.event} label={row.event_label} />
            {row.url ? (
              <AppLink href={row.url} className="min-w-0 text-slate-900 hover:text-brand-600 hover:underline">
                {row.description}
              </AppLink>
            ) : (
              <span className="min-w-0 text-slate-900">{row.description}</span>
            )}
          </div>
        </td>
        <td className="px-4 py-2.5 font-mono text-xs whitespace-nowrap text-slate-500" title={row.user_agent ?? undefined}>
          {row.ip ?? "—"}
        </td>
        <td className="px-4 py-2.5 text-right">
          {hasDiff && (
            <button type="button" className="btn-icon" onClick={() => setOpen((o) => !o)} aria-expanded={open} title="Lihat perubahan" data-testid="toggle-changes">
              <ChevronDownIcon className={clsx("size-4 transition", open && "rotate-180")} />
            </button>
          )}
        </td>
      </tr>
      {hasDiff && open && (
        <tr>
          <td colSpan={6} className="bg-slate-50/60 px-4 pt-1 pb-3">
            <Changes log={row} />
          </td>
        </tr>
      )}
    </tbody>
  );
}
