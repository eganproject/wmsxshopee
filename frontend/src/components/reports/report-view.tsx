"use client";

import type { FormEvent } from "react";
import { useRouter } from "@/lib/use-router";
import Link from "next/link";
import clsx from "clsx";
import { ArrowDownTrayIcon, ChevronRightIcon, DocumentChartBarIcon, FunnelIcon, HomeIcon, InformationCircleIcon, MagnifyingGlassIcon, XMarkIcon } from "@heroicons/react/24/outline";
import type { ReportCard, ReportCell, ReportFilter, ReportPage, ReportTone } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { AppLink } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { Icon } from "@/components/icon";
import { SelectInput } from "@/components/ui/select-input";
import { DateInput } from "@/components/ui/date-input";
import { MultiSearch } from "@/components/ui/multi-search";

export const REPORTS_PATH = "/laporan";

const TEXT_TONE: Record<Exclude<ReportTone, null>, string> = { rose: "text-rose-600", amber: "text-amber-600", emerald: "text-emerald-600", sky: "text-sky-600", muted: "text-slate-400" };
const BADGE: Record<string, string> = {
  rose: "bg-rose-50 text-rose-700",
  amber: "bg-amber-50 text-amber-800",
  emerald: "bg-emerald-50 text-emerald-700",
  sky: "bg-sky-50 text-sky-700",
  slate: "bg-slate-100 text-slate-600",
  brand: "bg-brand-50 text-brand-700",
};
const CARD_COLS: Record<number, string> = {
  2: "sm:grid-cols-2",
  3: "sm:grid-cols-3",
  4: "sm:grid-cols-2 lg:grid-cols-4",
  5: "sm:grid-cols-3 lg:grid-cols-5",
  6: "sm:grid-cols-3 lg:grid-cols-6",
  7: "sm:grid-cols-3 lg:grid-cols-7",
};

/** Tautan dari API: ke halaman Next bila /app/..., selain itu muat penuh. */
function Anchor({ href, className, title, children }: { href: string; className?: string; title?: string | null; children: React.ReactNode }) {
  return (
    <AppLink href={href} className={className} title={title ?? undefined}>
      {children}
    </AppLink>
  );
}

function Cell({ cell, align }: { cell: ReportCell; align?: "right" }) {
  if (cell.action !== undefined) {
    return (
      <div className="flex justify-end">
        {cell.action && (
          <Anchor href={cell.action.href} className="btn-icon" title={cell.action.title}>
            <DocumentChartBarIcon className="size-5" />
          </Anchor>
        )}
      </div>
    );
  }
  if (cell.badge) {
    return (
      <span
        className={clsx(
          "inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap",
          cell.badge.color === "brand" && "text-sm font-semibold tabular-nums",
          BADGE[cell.badge.color] ?? BADGE.slate,
        )}
      >
        {cell.badge.label}
      </span>
    );
  }

  const tone = cell.tone ? TEXT_TONE[cell.tone] : cell.bold ? "text-slate-900" : cell.mono ? "text-slate-700" : "text-slate-600";
  const text = (
    <span
      className={clsx(cell.mono && "font-mono whitespace-nowrap", cell.bold && "font-semibold", align === "right" && "tabular-nums", cell.truncate && "block max-w-40 truncate", tone)}
      title={cell.title ?? undefined}
    >
      {cell.prefix && <span className="mr-1 text-slate-500">{cell.prefix}</span>}
      {cell.href ? (
        <Anchor href={cell.href} className="hover:text-brand-600" title={cell.title}>
          {cell.text}
        </Anchor>
      ) : (
        cell.text
      )}
      {cell.unit && <span className="ml-1 text-xs font-normal text-slate-500">{cell.unit}</span>}
    </span>
  );

  return (
    <>
      {text}
      {cell.sub && <span className="block text-xs text-slate-500">{cell.sub}</span>}
      {cell.link &&
        (cell.link.href ? (
          <Anchor href={cell.link.href} className="block font-mono text-xs text-brand-600 hover:text-brand-700">
            {cell.link.label}
          </Anchor>
        ) : (
          <span className="block font-mono text-xs text-slate-500">{cell.link.label}</span>
        ))}
    </>
  );
}

function Card({ card }: { card: ReportCard }) {
  if (card.info) {
    return (
      <div className="card flex items-start gap-2 p-4 text-xs text-slate-500">
        <InformationCircleIcon className="size-4 shrink-0" />
        <span>{card.value}</span>
      </div>
    );
  }
  const value = card.tone ? (TEXT_TONE[card.tone as Exclude<ReportTone, null>] ?? "text-slate-900") : "text-slate-900";
  const body = (
    <>
      <p className="flex items-center gap-1 text-xs text-slate-500">
        {card.label} {card.hint && <Hint text={card.hint} />}
      </p>
      <p className={clsx("mt-1 font-semibold tabular-nums", card.small ? "text-sm font-medium text-slate-900" : clsx("text-xl", value))}>
        {card.value}
        {card.unit && <span className="ml-1 text-xs font-normal text-slate-500">{card.unit}</span>}
      </p>
      {card.sub && <p className="mt-1 text-xs text-slate-500">{card.sub}</p>}
      {card.link && (
        <Anchor href={card.link.href} className="text-xs text-brand-600 hover:underline">
          {card.link.label}
        </Anchor>
      )}
    </>
  );
  if (card.href) {
    return (
      <AppLink href={card.href} className={clsx("card p-4 transition hover:border-slate-300", card.active && "ring-2 ring-brand-500")} aria-pressed={card.active} data-testid="report-card-filter">
        {body}
      </AppLink>
    );
  }

  return (
    <div className="card p-4" data-testid="report-card-stat">
      {body}
    </div>
  );
}

/** Satu komponen untuk semua laporan: tab, kartu ringkasan, filter GET, tabel sel deklaratif, paginasi. */
export function ReportView({ data, slug }: { data: ReportPage; slug: string }) {
  const router = useRouter();
  const path = `${REPORTS_PATH}/${slug}`;
  const { report, columns, rows, pagination, query } = data;

  const submit = (form: HTMLFormElement) => {
    const params = new URLSearchParams();
    for (const [key, value] of new FormData(form).entries()) {
      if (typeof value === "string" && value.trim() !== "") params.set(key, value);
    }
    const qs = params.toString();
    router.push(qs ? `${path}?${qs}` : path);
  };
  const onSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    submit(e.currentTarget);
  };
  const autoSubmit = (e: React.ChangeEvent<HTMLSelectElement | HTMLInputElement>, clears: string[] = []) => {
    const form = e.currentTarget.form;
    if (!form) return;
    for (const name of clears) {
      const el = form.elements.namedItem(name);
      if (el instanceof HTMLSelectElement || el instanceof HTMLInputElement) el.value = "";
    }
    submit(form);
  };

  const renderFilter = (f: ReportFilter) => {
    switch (f.type) {
      case "search":
        if (f.multi_placeholder)
          return <MultiSearch key={f.name} defaultValue={String(f.value)} placeholder={f.placeholder ?? ""} multiPlaceholder={f.multi_placeholder} compact className="min-w-56" />;
        return (
          <div key={f.name} className="relative min-w-56 flex-1">
            <MagnifyingGlassIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
            <input type="search" name={f.name} defaultValue={String(f.value)} placeholder={f.placeholder} className="form-input pl-8" aria-label="Cari" />
          </div>
        );
      case "select":
        return (
          <SelectInput key={f.name} name={f.name} defaultValue={String(f.value)} className={clsx("form-input", f.width)} aria-label={f.label} onChange={(e) => autoSubmit(e, f.clears)}>
            {f.options?.map((o) => (
              <option key={o.value} value={o.value}>
                {o.text}
              </option>
            ))}
          </SelectInput>
        );
      case "date":
        return <DateInput key={f.name} type="date" name={f.name} defaultValue={String(f.value)} max={f.max ?? undefined} className="form-input lg:w-40" title={f.label} aria-label={f.label} />;
      case "number":
        return (
          <label key={f.name} className="flex items-center gap-2 text-sm whitespace-nowrap text-slate-600">
            {f.prefix}
            <input
              type="number"
              name={f.name}
              defaultValue={String(f.value)}
              min={f.min}
              max={f.max ?? undefined}
              className={clsx("form-input", f.width)}
              aria-label={`${f.prefix} ${f.suffix}`.trim()}
            />
            {f.suffix}
          </label>
        );
      case "check":
        return (
          <label key={f.name} className="flex items-center gap-2 text-sm whitespace-nowrap text-slate-600">
            <input type="checkbox" name={f.name} value="1" defaultChecked={Boolean(f.value)} className="form-checkbox" onChange={(e) => autoSubmit(e)} /> {f.label}
          </label>
        );
    }
  };

  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        <Link href={REPORTS_PATH} className="hover:text-slate-700">
          Laporan
        </Link>
        <ChevronRightIcon className="size-3.5" />
        <span className="font-medium text-slate-700">{report.title}</span>
      </div>
      <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex items-start gap-3">
          <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-600">
            <Icon name={report.icon} className="size-6" />
          </span>
          <div>
            <h1 className="text-xl font-semibold text-slate-900">{report.title}</h1>
            <p className="mt-0.5 text-sm text-slate-500">{report.description}</p>
          </div>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {data.actions.map((a) => (
            <AppLink key={a.label} href={a.href} className="btn-secondary">
              <Icon name={a.icon} className="size-5" /> {a.label}
            </AppLink>
          ))}
          <a href={data.urls.export} className="btn-secondary" title="Unduh Excel sesuai filter yang sedang dipakai">
            <ArrowDownTrayIcon className="size-5" /> Ekspor Excel
          </a>
        </div>
      </div>

      <nav className="mb-6 flex gap-1 overflow-x-auto rounded-xl border border-slate-200 bg-white p-1 shadow-sm" aria-label="Laporan lain">
        {data.tabs.map((tab) => {
          const active = tab.key === report.key;
          return (
            <AppLink
              key={tab.key}
              href={tab.href}
              aria-current={active ? "page" : undefined}
              className={clsx(
                "flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium whitespace-nowrap transition",
                active ? "bg-brand-50 text-brand-700" : "text-slate-600 hover:bg-slate-50 hover:text-slate-900",
              )}
            >
              <Icon name={tab.icon} className="size-5" /> {tab.label}
            </AppLink>
          );
        })}
      </nav>

      {data.cards.length > 0 && (
        <div className={clsx("mb-6 grid grid-cols-2 gap-4", CARD_COLS[data.cards.length] ?? "sm:grid-cols-3 lg:grid-cols-4")}>
          {data.cards.map((card, i) => (
            <Card key={`${card.label}-${i}`} card={card} />
          ))}
        </div>
      )}

      <div className="card">
        <form onSubmit={onSubmit} className="flex flex-col gap-3 border-b border-slate-100 p-4 lg:flex-row lg:flex-wrap lg:items-start" data-testid="report-filters">
          {data.filters.map(renderFilter)}
          <div className="flex gap-2">
            <button type="submit" className="btn-secondary">
              <FunnelIcon className="size-5" /> {report.submit_label}
            </button>
            {data.filtered && (
              <Link href={path} className="btn-icon" title="Reset filter" aria-label="Reset filter">
                <XMarkIcon className="size-5" />
              </Link>
            )}
          </div>
        </form>

        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                {columns.map((c) => (
                  <th key={c.key} className={clsx("h-8 px-4 py-0 font-normal", c.align === "right" && "text-right")}>
                    <span className="whitespace-nowrap">
                      {c.label} {c.hint && <Hint text={c.hint} />}
                    </span>
                  </th>
                ))}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {rows.length === 0 ? (
                <EmptyState colSpan={columns.length} icon={(props) => <Icon name={report.icon} className={props.className} />} title={data.empty.title} description={data.empty.description} />
              ) : (
                rows.map((row, i) => (
                  <tr key={i} className="hover:bg-slate-50/60" data-testid="row">
                    {columns.map((c) => (
                      <td key={c.key} className={clsx("px-4 py-2.5", c.align === "right" && "text-right whitespace-nowrap")}>
                        {row[c.key] ? <Cell cell={row[c.key]} align={c.align} /> : null}
                      </td>
                    ))}
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>

        {pagination.last_page > 1 && (
          <div className="border-t border-slate-100 px-5 py-4">
            <Pagination
              current={pagination.current_page}
              last={pagination.last_page}
              total={pagination.total}
              from={pagination.from}
              to={pagination.to}
              href={(page) => `${path}${withQuery(query, { page: String(page) })}`}
            />
          </div>
        )}
      </div>

      {report.note && (
        <p className="mt-4 flex items-start gap-1.5 text-xs text-slate-500">
          <InformationCircleIcon className="size-4 shrink-0" /> <span>{report.note}</span>
        </p>
      )}
    </>
  );
}
