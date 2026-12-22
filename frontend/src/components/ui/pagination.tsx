import Link from "next/link";
import clsx from "clsx";
import { ChevronLeftIcon, ChevronRightIcon } from "@heroicons/react/24/outline";
import { num } from "@/lib/format";

type Props = { current: number; last: number; total: number; from: number | null; to: number | null; href: (page: number) => string };

/** Navigasi halaman ala paginator Laravel: angka di sekitar halaman aktif, elipsis, panah. */
export function Pagination({ current, last, total, from, to, href }: Props) {
  if (last <= 1) return null;

  const pages: (number | "...")[] = [];
  for (let p = 1; p <= last; p++) {
    if (p === 1 || p === last || Math.abs(p - current) <= 2) pages.push(p);
    else if (pages[pages.length - 1] !== "...") pages.push("...");
  }

  return (
    <nav className="flex flex-wrap items-center justify-between gap-3" aria-label="Navigasi halaman">
      <p className="text-sm text-slate-500">
        Menampilkan {num(from ?? 0)}–{num(to ?? 0)} dari {num(total)}
      </p>
      <div className="flex items-center gap-1">
        <Link href={href(Math.max(1, current - 1))} aria-disabled={current === 1} className={clsx("btn-icon", current === 1 && "pointer-events-none opacity-40")} aria-label="Sebelumnya">
          <ChevronLeftIcon className="size-4" />
        </Link>
        {pages.map((p, i) =>
          p === "..." ? (
            <span key={`e${i}`} className="px-1 text-sm text-slate-400">
              …
            </span>
          ) : (
            <Link
              key={p}
              href={href(p)}
              aria-current={p === current ? "page" : undefined}
              className={clsx("inline-flex h-8 min-w-8 items-center justify-center rounded-lg px-2 text-sm", p === current ? "bg-slate-900 text-white" : "text-slate-700 hover:bg-slate-100")}
            >
              {num(p)}
            </Link>
          ),
        )}
        <Link href={href(Math.min(last, current + 1))} aria-disabled={current === last} className={clsx("btn-icon", current === last && "pointer-events-none opacity-40")} aria-label="Berikutnya">
          <ChevronRightIcon className="size-4" />
        </Link>
      </div>
    </nav>
  );
}
