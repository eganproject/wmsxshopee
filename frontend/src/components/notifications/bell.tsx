"use client";

import { useCallback, useEffect, useRef, useState, useTransition } from "react";
import { usePathname } from "next/navigation";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { BellIcon, CheckCircleIcon } from "@heroicons/react/24/outline";
import type { MasterResult, NotificationsSummary } from "@/lib/types";
import { clientApi } from "@/lib/client-api";
import { num } from "@/lib/format";
import { AppLink } from "@/components/ui/app-link";
import { useToast } from "@/components/ui/toast";

/** Event window yang dipancarkan setelah notifikasi ditandai dibaca, supaya lonceng memuat ulang ringkasannya. */
export const NOTIFICATIONS_CHANGED = "optima:notifications-changed";

const DOTS: Record<string, string> = { rose: "bg-rose-500", amber: "bg-amber-500", slate: "bg-slate-400" };

/** Lonceng notifikasi di topbar (padanan x-notification-bell): angka merah = peringatan baru, dropdown ringkasan per grup. */
export function NotificationBell({ href }: { href: string }) {
  const pathname = usePathname();
  const router = useRouter();
  const toast = useToast();
  const [summary, setSummary] = useState<NotificationsSummary | null>(null);
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [, startTransition] = useTransition();
  const ref = useRef<HTMLDivElement>(null);

  const load = useCallback(() => {
    clientApi<NotificationsSummary>("/api/notifications/summary")
      .then(setSummary)
      .catch(() => undefined);
  }, []);

  // Dimuat ulang tiap pindah halaman dan saat halaman Notifikasi menandai dibaca; server menyimpan ringkasan 60 detik, jadi murah.
  useEffect(() => {
    load();
    window.addEventListener(NOTIFICATIONS_CHANGED, load);

    return () => window.removeEventListener(NOTIFICATIONS_CHANGED, load);
  }, [load, pathname]);

  useEffect(() => {
    if (!open) return;
    const onClick = (e: MouseEvent) => !ref.current?.contains(e.target as Node) && setOpen(false);
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && setOpen(false);
    document.addEventListener("mousedown", onClick);
    document.addEventListener("keydown", onKey);

    return () => {
      document.removeEventListener("mousedown", onClick);
      document.removeEventListener("keydown", onKey);
    };
  }, [open]);

  const markAll = async () => {
    setBusy(true);
    try {
      const result = await clientApi<MasterResult>("/api/notifications/read", { method: "POST", json: {} });
      toast.push(result.type, result.message);
      load();
      startTransition(() => router.refresh());
    } catch (e) {
      toast.push("error", e instanceof Error ? e.message : "Gagal menandai.");
    } finally {
      setBusy(false);
    }
  };

  const unread = summary?.unread ?? 0;

  return (
    <div className="relative" ref={ref}>
      <button
        type="button"
        className="btn-icon relative"
        onClick={() => setOpen((o) => !o)}
        title="Notifikasi"
        aria-label={`Notifikasi${unread ? ` (${unread} baru)` : ""}`}
        aria-expanded={open}
        data-testid="notification-bell"
      >
        <BellIcon />
        {unread > 0 ? (
          <span
            className="absolute -top-0.5 -right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] leading-none font-semibold text-white tabular-nums"
            data-testid="notification-count"
          >
            {unread > 99 ? "99+" : unread}
          </span>
        ) : summary && summary.total > 0 ? (
          <span className="absolute top-1 right-1 size-1.5 rounded-full bg-slate-400" data-testid="notification-read-dot"></span>
        ) : null}
      </button>

      {open && (
        <div className="absolute right-0 mt-1.5 w-72 overflow-hidden rounded-xl border border-slate-200 bg-white p-1 shadow-lg sm:w-80" data-testid="notification-menu">
          <div className="flex items-center justify-between gap-2 px-2.5 pt-2 pb-1.5">
            <p className="text-sm font-medium text-slate-900">
              Notifikasi
              {unread > 0 && <span className="ml-1 rounded-full bg-rose-50 px-1.5 py-0.5 text-xs font-medium text-rose-700 tabular-nums">{num(unread)} baru</span>}
            </p>
            {unread > 0 && (
              <button type="button" className="text-xs font-medium text-brand-600 hover:text-brand-700" onClick={markAll} disabled={busy}>
                Tandai semua dibaca
              </button>
            )}
          </div>
          {summary && summary.groups.length > 0 ? (
            summary.groups.map((group) => (
              <AppLink
                key={group.key}
                href={`${href}#${group.key}`}
                className={clsx("flex items-start gap-2.5 rounded-lg px-2.5 py-2 hover:bg-slate-100", !group.unread && "opacity-70")}
                onClick={() => setOpen(false)}
              >
                <span className={clsx("mt-1.5 size-2 shrink-0 rounded-full", group.unread ? (DOTS[group.tone] ?? "bg-slate-400") : "bg-slate-300")}></span>
                <span className="min-w-0 flex-1">
                  <span className={clsx("block text-sm text-slate-900", group.unread && "font-medium")}>{group.label}</span>
                  <span className="block truncate text-xs text-slate-500">
                    {group.unread ? `${num(group.unread)} baru · ` : "Sudah dibaca · "}
                    {group.hint}
                  </span>
                </span>
                <span className="text-sm font-semibold text-slate-900 tabular-nums">{num(group.count)}</span>
              </AppLink>
            ))
          ) : (
            <div className="flex flex-col items-center gap-1.5 px-2.5 py-6 text-center text-sm text-slate-500">
              <CheckCircleIcon className="size-6 text-emerald-600" />
              {summary ? "Tidak ada peringatan." : "Memuat..."}
            </div>
          )}
          <div className="my-1 border-t border-slate-100" />
          <AppLink href={href} className="flex h-7 items-center justify-center rounded-lg text-sm text-slate-600 hover:bg-slate-100" onClick={() => setOpen(false)}>
            Lihat semua notifikasi
          </AppLink>
        </div>
      )}
    </div>
  );
}
