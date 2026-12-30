"use client";

import { useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { CheckBadgeIcon, CheckIcon, ShoppingBagIcon } from "@heroicons/react/24/outline";
import type { MasterResult, NotificationGroup, NotificationItem, NotificationsPage } from "@/lib/types";
import { clientApi } from "@/lib/client-api";
import { num } from "@/lib/format";
import { AppLink } from "@/components/ui/app-link";
import { PageHead } from "@/components/ui/page-head";
import { Icon } from "@/components/icon";
import { useToast } from "@/components/ui/toast";
import { NOTIFICATIONS_CHANGED } from "./bell";

const TONES: Record<string, string> = { rose: "bg-rose-50 text-rose-700", amber: "bg-amber-50 text-amber-700", slate: "bg-slate-100 text-slate-600" };
const TEXT: Record<string, string> = { rose: "text-rose-600", amber: "text-amber-700", emerald: "text-emerald-700", muted: "text-slate-500" };

function useMarkRead() {
  const router = useRouter();
  const toast = useToast();
  const [busy, setBusy] = useState<string | null>(null);
  const [, startTransition] = useTransition();

  const mark = async (key: string, body: { group?: string; item?: string }) => {
    setBusy(key);
    try {
      const result = await clientApi<MasterResult>("/api/notifications/read", { method: "POST", json: body });
      toast.push(result.type, result.message);
      window.dispatchEvent(new Event(NOTIFICATIONS_CHANGED));
      startTransition(() => router.refresh());
    } catch (e) {
      toast.push("error", e instanceof Error ? e.message : "Gagal menandai.");
    } finally {
      setBusy(null);
    }
  };

  return { mark, busy };
}

/** Halaman Notifikasi (padanan notifications/index.blade.php): kartu per grup + daftar contoh baris. */
export function NotificationsView({ data }: { data: NotificationsPage }) {
  const { mark, busy } = useMarkRead();
  const active = [...data.groups.filter((g) => g.count > 0)].sort((a, b) => Number(b.unread > 0) - Number(a.unread > 0));

  return (
    <>
      <PageHead
        title="Notifikasi"
        description="Peringatan stok dan pekerjaan yang tertunda di gudang yang bisa Anda akses. Peringatan tetap tampil selama masalahnya belum selesai; yang sudah dibaca tidak dihitung di lonceng."
      >
        {data.unread > 0 && (
          <button type="button" className="btn-secondary" onClick={() => mark("all", {})} disabled={busy !== null} data-testid="mark-all-read">
            <CheckIcon className="size-5" /> Tandai semua dibaca ({num(data.unread)})
          </button>
        )}
        {data.urls.reorder && (
          <AppLink href={data.urls.reorder} className="btn-secondary">
            <ShoppingBagIcon className="size-5" /> Saran Pembelian
          </AppLink>
        )}
      </PageHead>

      {data.groups.length > 0 && (
        <div className="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          {data.groups.map((group) => (
            <a key={group.key} href={`#${group.key}`} className="card flex items-center gap-3 p-4 hover:bg-slate-50/60" data-testid="group-card">
              <span className={clsx("flex size-9 shrink-0 items-center justify-center rounded-lg", group.count ? TONES[group.tone] : "bg-emerald-50 text-emerald-700")}>
                <Icon name={group.count ? group.icon : "check-circle"} className="size-5" />
              </span>
              <span className="min-w-0 flex-1">
                <span className="block text-xs text-slate-500">{group.label}</span>
                <span className="block text-lg font-semibold text-slate-900 tabular-nums">{num(group.count)}</span>
              </span>
              {group.unread > 0 && <span className="shrink-0 rounded-full bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-700 tabular-nums">{num(group.unread)} baru</span>}
            </a>
          ))}
        </div>
      )}

      {active.length === 0 && (
        <div className="card px-5 py-16 text-center">
          <CheckBadgeIcon className="mx-auto size-12 text-emerald-600" />
          <p className="mt-3 font-medium text-slate-700">Tidak ada peringatan</p>
          <p className="text-sm text-slate-500">Stok aman dan tidak ada pekerjaan yang tertunda.</p>
        </div>
      )}

      <div className="space-y-5">
        {active.map((group) => (
          <GroupSection key={group.key} group={group} mark={mark} busy={busy} />
        ))}
      </div>
    </>
  );
}

function GroupSection({ group, mark, busy }: { group: NotificationGroup; mark: (key: string, body: { group?: string; item?: string }) => Promise<void>; busy: string | null }) {
  return (
    <section id={group.key} className="card scroll-mt-16" data-testid="group-section">
      <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-3">
        <div className="flex items-center gap-2">
          <span className={clsx("flex size-7 items-center justify-center rounded-lg", TONES[group.tone])}>
            <Icon name={group.icon} className="size-4" />
          </span>
          <div>
            <h2 className="text-base font-semibold text-slate-900">
              {group.label} <span className="text-slate-500 tabular-nums">({num(group.count)})</span>
              {group.unread > 0 ? (
                <span className="ml-1 rounded-full bg-rose-50 px-2 py-0.5 align-middle text-xs font-medium text-rose-700 tabular-nums">{num(group.unread)} baru</span>
              ) : (
                <span className="ml-1 rounded-full bg-slate-100 px-2 py-0.5 align-middle text-xs font-medium text-slate-500">Sudah dibaca</span>
              )}
            </h2>
            <p className="text-xs text-slate-500">{group.hint}</p>
          </div>
        </div>
        <div className="flex flex-wrap items-center gap-3 text-sm">
          {group.unread > 0 && (
            <button
              type="button"
              className="inline-flex items-center gap-1 text-slate-600 hover:text-slate-900"
              onClick={() => mark(group.key, { group: group.key })}
              disabled={busy !== null}
              data-testid="mark-group-read"
            >
              <CheckIcon className="size-4" /> Tandai dibaca
            </button>
          )}
          {group.actions.map((action) => (
            <AppLink key={action.label} href={action.url} className={action.primary ? "font-medium text-brand-600 hover:text-brand-700" : "text-slate-600 hover:text-slate-900"}>
              {action.label}
            </AppLink>
          ))}
        </div>
      </div>
      <ul className="divide-y divide-slate-100">
        {group.items.map((item) => (
          <ItemRow key={item.key} group={group.key} item={item} mark={mark} busy={busy} />
        ))}
        {group.more > 0 && <li className="px-5 py-2.5 text-xs text-slate-500">dan {num(group.more)} lainnya</li>}
      </ul>
    </section>
  );
}

function ItemRow({ group, item, mark, busy }: { group: string; item: NotificationItem; mark: (key: string, body: { group?: string; item?: string }) => Promise<void>; busy: string | null }) {
  const titleClass = clsx("text-sm font-medium text-slate-900", item.mono && "font-mono");

  return (
    <li className={clsx("relative flex items-center gap-3 px-5 py-2.5", item.unread && "bg-brand-50/40")} data-testid="alert-item">
      {item.unread && <span className="absolute top-1/2 left-2 size-1.5 -translate-y-1/2 rounded-full bg-brand-600" title="Baru" data-testid="alert-unread"></span>}
      <div className="min-w-0 flex-1">
        {item.title_url ? (
          <AppLink href={item.title_url} className={clsx(titleClass, "hover:text-brand-600")}>
            {item.title}
          </AppLink>
        ) : (
          <p className={titleClass}>{item.title}</p>
        )}
        {item.subtitle && <p className="truncate text-xs text-slate-500">{item.subtitle}</p>}
        {item.lines.map((line, i) => (
          <p key={i} className={clsx("text-xs", line.tone ? TEXT[line.tone] : "text-slate-500", line.mono && "font-mono font-medium")}>
            {line.text}
          </p>
        ))}
      </div>
      {(item.right || item.action) && (
        <div className="shrink-0 text-right">
          {item.action && (
            <AppLink href={item.action.url} className={item.action.icon ? "btn-secondary px-2.5 py-1 text-xs" : "text-xs font-medium text-brand-600 hover:text-brand-700"}>
              {item.action.icon && <Icon name={item.action.icon} className="size-4" />} {item.action.label}
            </AppLink>
          )}
          {item.right?.primary && (
            <p
              className={clsx(
                "text-xs font-medium tabular-nums",
                item.right.primary_tone ? TEXT[item.right.primary_tone] : "text-slate-700",
                item.right.primary_tone === "muted" && "max-w-xs truncate font-normal",
              )}
            >
              {item.right.primary}
            </p>
          )}
          {item.right?.secondary && (
            <p className={clsx("text-xs text-slate-500 tabular-nums", item.action && "mt-1")} title={item.right.secondary_title ?? undefined}>
              {item.right.secondary}
            </p>
          )}
        </div>
      )}
      {item.unread ? (
        <button
          type="button"
          className="btn-icon size-7 shrink-0"
          title="Tandai dibaca"
          aria-label="Tandai dibaca"
          onClick={() => mark(`${group}:${item.key}`, { group, item: item.key })}
          disabled={busy !== null}
          data-testid="mark-item-read"
        >
          <CheckIcon className="size-4" />
        </button>
      ) : (
        <span className="size-7 shrink-0" aria-hidden="true"></span>
      )}
    </li>
  );
}
