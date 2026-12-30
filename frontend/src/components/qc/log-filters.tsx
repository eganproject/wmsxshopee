"use client";

import type { ReactNode } from "react";
import { useRef } from "react";
import { useRouter } from "@/lib/use-router";
import Link from "next/link";
import { FunnelIcon, MagnifyingGlassIcon, XMarkIcon } from "@heroicons/react/24/outline";
import type { QcLogPage } from "@/lib/types";
import { SelectInput } from "@/components/ui/select-input";
import { DateInput } from "@/components/ui/date-input";

type Props = {
  data: QcLogPage;
  path: string;
  placeholder: string;
  /** Kunci query yang ikut dipertahankan (mis. user) dan dihitung sebagai filter aktif. */
  keep?: string[];
  children?: ReactNode;
};

/** Filter tab riwayat QC: cari, gudang, rentang tanggal, plus kontrol tambahan per tab. */
export function LogFilters({ data, path, placeholder, keep = [], children }: Props) {
  const router = useRouter();
  const formRef = useRef<HTMLFormElement>(null);
  const { query } = data;

  const submit = (form: HTMLFormElement) => {
    const params = new URLSearchParams();
    for (const key of keep) if (query[key]) params.set(key, query[key]);
    for (const [key, value] of new FormData(form).entries()) {
      if (typeof value === "string" && value.trim() !== "") params.set(key, value);
    }
    const qs = params.toString();
    router.push(`${path}${qs ? `?${qs}` : ""}`);
  };
  const autoSubmit = () => formRef.current && submit(formRef.current);
  const filtered = ["search", "warehouse", "from", "to", "context", ...keep].some((k) => query[k]);

  return (
    <form
      ref={formRef}
      onSubmit={(e) => {
        e.preventDefault();
        submit(e.currentTarget);
      }}
      className="flex flex-col gap-3 border-b border-slate-100 p-4 lg:flex-row lg:items-center"
    >
      <div className="relative flex-1">
        <MagnifyingGlassIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
        <input type="search" name="search" defaultValue={query.search ?? ""} placeholder={placeholder} className="form-input pl-8" />
      </div>
      {children && <ExtraControls onChange={autoSubmit}>{children}</ExtraControls>}
      <SelectInput name="warehouse" defaultValue={query.warehouse ?? ""} className="form-input lg:w-48" onChange={autoSubmit} aria-label="Gudang">
        <option value="">Semua gudang</option>
        {data.warehouses.map((w) => (
          <option key={w.id} value={w.id}>
            {w.code} · {w.name}
          </option>
        ))}
      </SelectInput>
      <DateInput type="date" name="from" defaultValue={data.from} className="form-input lg:w-40" title="Dari tanggal" aria-label="Dari tanggal" />
      <DateInput type="date" name="to" defaultValue={data.to} className="form-input lg:w-40" title="Sampai tanggal" aria-label="Sampai tanggal" />
      <div className="flex gap-2">
        <button type="submit" className="btn-secondary">
          <FunnelIcon className="size-5" /> Filter
        </button>
        {filtered && (
          <Link href={path} className="btn-icon" title="Reset filter">
            <XMarkIcon className="size-5" />
          </Link>
        )}
      </div>
    </form>
  );
}

/** Pembungkus agar select tambahan dari tab ikut mengirim form saat berubah. */
function ExtraControls({ children, onChange }: { children: ReactNode; onChange: () => void }) {
  return (
    // Hanya saat <select> (nilai pilihan) berubah; kotak ketik pencarian SelectInput juga memicu onChange.
    <div className="contents" onChange={(e) => e.target instanceof HTMLSelectElement && onChange()}>
      {children}
    </div>
  );
}
