"use client";

import Link from "next/link";
import clsx from "clsx";
import type { OrderList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { useOrdersScope } from "./scope";
import { num } from "@/lib/format";

/** Tab status gudang: Semua, Draft, Dikonfirmasi, ..., Batal. */
export function StatusTabs({ data }: { data: OrderList }) {
  const { base } = useOrdersScope();
  const current = data.query.status ?? "";

  return (
    <div className="mb-4 flex gap-1 overflow-x-auto border-b border-slate-200 text-sm" role="tablist">
      {data.tabs.map((tab) => {
        const active = current === tab.key;

        return (
          <Link
            key={tab.key}
            href={`${base}${withQuery(data.query, { status: tab.key || null })}`}
            title={tab.hint + (tab.next ? ` Berikutnya: ${tab.next}` : "")}
            role="tab"
            aria-selected={active}
            className={clsx("-mb-px border-b-2 px-3 py-2 whitespace-nowrap", active ? "border-brand-500 font-medium text-slate-900" : "border-transparent text-slate-500 hover:text-slate-700")}
          >
            {tab.label} <span className="ml-1 text-xs text-slate-400">{num(tab.total)}</span>
          </Link>
        );
      })}
    </div>
  );
}
