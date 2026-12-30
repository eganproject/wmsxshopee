"use client";

import { useRouter } from "@/lib/use-router";
import { useTransition, type FormEvent } from "react";
import { DateInput } from "@/components/ui/date-input";

function iso(date: Date): string {
  return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
}

/** Rentang tanggal rekap resi (?resi_from & ?resi_to), plus tombol cepat 7/14/30 hari. */
export function ResiRangeForm({ from, to, warehouseId }: { from: string; to: string; warehouseId: number | null }) {
  const router = useRouter();
  const [pending, startTransition] = useTransition();
  const today = iso(new Date());

  function go(nextFrom: string, nextTo: string) {
    const query = new URLSearchParams();
    if (warehouseId) query.set("warehouse", String(warehouseId));
    query.set("resi_from", nextFrom);
    query.set("resi_to", nextTo);
    startTransition(() => router.push(`/?${query}`));
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    go(String(form.get("resi_from") || from), String(form.get("resi_to") || to));
  }

  function quick(days: number) {
    const start = new Date();
    start.setDate(start.getDate() - (days - 1));
    go(iso(start), today);
  }

  return (
    <form onSubmit={submit} className="flex flex-wrap items-center gap-2 text-sm" aria-busy={pending}>
      <label className="flex items-center gap-1.5 text-slate-500">
        Dari
        <DateInput type="date" name="resi_from" defaultValue={from} max={today} className="form-input w-auto py-1" aria-label="Tanggal awal rekap resi" />
      </label>
      <label className="flex items-center gap-1.5 text-slate-500">
        s/d
        <DateInput type="date" name="resi_to" defaultValue={to} max={today} className="form-input w-auto py-1" aria-label="Tanggal akhir rekap resi" />
      </label>
      <button type="submit" className="btn-secondary py-1" disabled={pending}>
        Terapkan
      </button>
      <span className="flex items-center gap-1 text-xs text-slate-500">
        {[7, 14, 30].map((days) => (
          <button key={days} type="button" onClick={() => quick(days)} className="rounded-md px-1.5 py-0.5 hover:bg-slate-100 hover:text-slate-900">
            {days} hari
          </button>
        ))}
      </span>
    </form>
  );
}
