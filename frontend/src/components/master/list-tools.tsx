"use client";

import { useCallback, useRef, useState, useTransition, type ReactNode } from "react";
import { useRouter } from "@/lib/use-router";
import Link from "next/link";
import clsx from "clsx";
import { AppLink } from "@/components/ui/app-link";
import { FunnelIcon, MagnifyingGlassIcon, PencilSquareIcon, QrCodeIcon, TrashIcon, XMarkIcon } from "@heroicons/react/24/outline";
import type { MasterResult } from "@/lib/types";
import { clientApi } from "@/lib/client-api";
import { useToast } from "@/components/ui/toast";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { SelectInput } from "@/components/ui/select-input";
import { MultiSearch } from "@/components/ui/multi-search";

/**
 * Form filter daftar: kolom cari + select (auto-submit) + Filter / Reset. Pindah halaman lewat router, bukan reload.
 * `multi` memakai kotak cari banyak baris (tempel banyak SKU sekaligus) untuk daftar yang berhubungan dengan produk.
 */
export function ListFilters({
  path,
  search,
  placeholder,
  filtered,
  children,
  resetHref = path,
  multi = false,
  wrap = false,
}: {
  path: string;
  search: string;
  placeholder: string;
  filtered: boolean;
  children?: ReactNode;
  resetHref?: string;
  /** Kotak cari banyak baris (tempel banyak SKU sekaligus) untuk daftar yang berhubungan dengan produk. */
  multi?: boolean;
  /** Banyak kontrol filter: izinkan turun baris di layar lebar (kolom cari tetap minimal ~18rem). */
  wrap?: boolean;
}) {
  const router = useRouter();
  const formRef = useRef<HTMLFormElement>(null);

  const submit = (form: HTMLFormElement) => {
    const params = new URLSearchParams();
    for (const [key, value] of new FormData(form).entries()) {
      if (typeof value === "string" && value.trim() !== "") params.set(key, value);
    }
    const qs = params.toString();
    router.push(`${path}${qs ? `?${qs}` : ""}`);
  };

  return (
    <form
      ref={formRef}
      onSubmit={(e) => {
        e.preventDefault();
        submit(e.currentTarget);
      }}
      onChange={(e) => {
        if (e.target instanceof HTMLSelectElement) submit(e.currentTarget);
      }}
      className={clsx("flex flex-col gap-3 border-b border-slate-100 p-4 md:flex-row md:items-start", wrap && "md:flex-wrap")}
      data-testid="list-filters"
    >
      {multi ? (
        <MultiSearch defaultValue={search} placeholder={placeholder} compact className={clsx(wrap && "md:min-w-72")} />
      ) : (
        <div className={clsx("relative flex-1", wrap && "md:min-w-72")}>
          <MagnifyingGlassIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
          <input type="search" name="search" defaultValue={search} placeholder={placeholder} className="form-input pl-8" />
        </div>
      )}
      {children}
      <div className="flex gap-2">
        <button type="submit" className="btn-secondary">
          <FunnelIcon className="size-5" /> Filter
        </button>
        {filtered && (
          <Link href={resetHref} className="btn-icon" title="Reset filter">
            <XMarkIcon className="size-5" />
          </Link>
        )}
      </div>
    </form>
  );
}

/** Select status Aktif / Nonaktif untuk ListFilters. */
export function StatusSelect({ value, options, className = "md:w-40" }: { value: string; options: { value: string; label: string }[]; className?: string }) {
  return (
    <SelectInput name="status" defaultValue={value} className={`form-input ${className}`} aria-label="Status">
      <option value="">Semua status</option>
      {options.map((o) => (
        <option key={o.value} value={o.value}>
          {o.label}
        </option>
      ))}
    </SelectInput>
  );
}

export function WarehouseSelect({ value, options, className = "md:w-56" }: { value: string; options: { id: number; code: string; name: string }[]; className?: string }) {
  return (
    <SelectInput name="warehouse" defaultValue={value} className={`form-input ${className}`} aria-label="Gudang">
      <option value="">Semua gudang</option>
      {options.map((w) => (
        <option key={w.id} value={w.id}>
          {w.code} · {w.name}
        </option>
      ))}
    </SelectInput>
  );
}

export function EditLink({ href, title = "Edit" }: { href: string; title?: string }) {
  return (
    <AppLink href={href} className="btn-icon" title={title}>
      <PencilSquareIcon className="size-5" />
    </AppLink>
  );
}

export function LabelLink({ href, title = "Cetak label" }: { href: string; title?: string }) {
  return (
    <a href={href} className="btn-icon" title={title}>
      <QrCodeIcon className="size-5" />
    </a>
  );
}

/** Tombol hapus baris dengan dialog konfirmasi; hasil (sukses / ditolak) tampil sebagai toast lalu daftar dimuat ulang. */
export function DeleteButton({ url, title, message }: { url: string; title: string; message: string }) {
  const router = useRouter();
  const toast = useToast();
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [, startTransition] = useTransition();
  const cancel = useCallback(() => !busy && setOpen(false), [busy]);

  const destroy = async () => {
    setBusy(true);
    try {
      const result = await clientApi<MasterResult>(url, { method: "DELETE" });
      toast.push(result.type, result.message);
      startTransition(() => router.refresh());
    } catch (err) {
      toast.push("error", err instanceof Error ? err.message : "Gagal menghapus.");
    } finally {
      setBusy(false);
      setOpen(false);
    }
  };

  return (
    <>
      <button type="button" className="btn-icon hover:bg-rose-50 hover:text-rose-600" title="Hapus" onClick={() => setOpen(true)}>
        <TrashIcon className="size-5" />
      </button>
      <ConfirmDialog options={open ? { title, message, confirmText: "Hapus", variant: "danger" } : null} onConfirm={destroy} onCancel={cancel} busy={busy} />
    </>
  );
}

/** Pilihan baris (centang) untuk cetak label / aksi massal. */
export function useSelection(ids: number[]) {
  const [selected, setSelected] = useState<number[]>([]);
  const onPage = selected.filter((id) => ids.includes(id));
  const allSelected = ids.length > 0 && ids.every((id) => selected.includes(id));

  return {
    selected: onPage,
    isSelected: (id: number) => selected.includes(id),
    toggle: (id: number) => setSelected((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id])),
    toggleAll: () => setSelected(allSelected ? selected.filter((id) => !ids.includes(id)) : [...new Set([...selected, ...ids])]),
    allSelected,
    clear: () => setSelected([]),
  };
}

export function SelectAllHeader({ checked, onChange }: { checked: boolean; onChange: () => void }) {
  return (
    <th className="w-10 py-0 pr-0 pl-4">
      <input type="checkbox" className="form-checkbox block" title="Pilih semua di halaman ini" aria-label="Pilih semua" checked={checked} onChange={onChange} />
    </th>
  );
}

export function SelectCell({ checked, onChange }: { checked: boolean; onChange: () => void }) {
  return (
    <td className="w-10 py-2.5 pr-0 pl-4">
      <input type="checkbox" className="form-checkbox block" checked={checked} onChange={onChange} aria-label="Pilih" />
    </td>
  );
}

/** Bilah aksi baris terpilih: kirim ID ke halaman Cetak Label (GET), plus aksi tambahan lewat children. */
export function SelectionBar({ selected, labelsUrl, param, onClear, children }: { selected: number[]; labelsUrl: string; param: string; onClear: () => void; children?: ReactNode }) {
  if (selected.length === 0) return null;

  return (
    <div className="flex flex-wrap items-center gap-3 border-b border-slate-100 bg-slate-50 px-4 py-2 text-sm" data-testid="selection-bar">
      <span className="text-slate-600">
        <span className="font-semibold text-slate-900">{selected.length}</span> dipilih
      </span>
      <form method="GET" action={labelsUrl}>
        {selected.map((id) => (
          <input key={id} type="hidden" name={`${param}[]`} value={id} />
        ))}
        <button type="submit" className="btn-primary">
          <QrCodeIcon className="size-5" /> Cetak Label
        </button>
      </form>
      {children}
      <button type="button" className="text-slate-500 hover:text-slate-900" onClick={onClear}>
        Batalkan pilihan
      </button>
    </div>
  );
}

/** Paginasi di bawah tabel daftar. */
export function ListFooter({ children }: { children: ReactNode }) {
  return <div className="border-t border-slate-100 px-5 py-4">{children}</div>;
}
