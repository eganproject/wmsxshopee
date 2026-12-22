"use client";

import { useCallback, useEffect, useRef, useState, useTransition } from "react";
import { useRouter } from "next/navigation";
import Link from "next/link";
import clsx from "clsx";
import { FunnelIcon, MagnifyingGlassIcon, NoSymbolIcon, PlusIcon, TrashIcon, XMarkIcon } from "@heroicons/react/24/outline";
import type { ActionResult, QcExemptList } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { withQuery } from "@/lib/query";
import { useToast } from "@/components/ui/toast";
import { ConfirmDialog, type ConfirmOptions } from "@/components/ui/confirm-dialog";
import { EmptyState } from "@/components/ui/empty-state";
import { LogPagination } from "./log-tables";

type Pending = { options: ConfirmOptions; url: string };
type VariantOption = { value: number; text: string };

/** Tab SKU Tanpa Scan: tambah varian (cari lalu pilih), daftar, hapus dengan konfirmasi. */
export function ExemptView({ data }: { data: QcExemptList }) {
  const router = useRouter();
  const toast = useToast();
  const [pending, setPending] = useState<Pending | null>(null);
  const [busy, setBusy] = useState(false);
  const [, startTransition] = useTransition();
  const cancelPending = useCallback(() => !busy && setPending(null), [busy]);

  const refresh = () => startTransition(() => router.refresh());

  const destroy = async () => {
    if (!pending) return;
    setBusy(true);
    try {
      const result = await clientApi<ActionResult>(pending.url, {
        method: "DELETE",
      });
      toast.push(result.type, result.message);
      refresh();
    } catch (err) {
      toast.push("error", err instanceof Error ? err.message : "Gagal menghapus.");
    } finally {
      setBusy(false);
      setPending(null);
    }
  };

  return (
    <>
      {data.can.qc_settings && <AddForm data={data} onAdded={refresh} />}

      <div className="card">
        <SearchForm query={data.query} />
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className="h-8 px-4 py-0 font-normal">SKU</th>
                <th className="h-8 px-4 py-0 font-normal">Produk / Varian</th>
                <th className="h-8 px-4 py-0 font-normal">Alasan</th>
                <th className="h-8 px-4 py-0 font-normal">Ditambahkan</th>
                <th className="h-8 px-4 py-0 text-right font-normal">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {data.rows.map((row) => (
                <tr key={row.id} className="hover:bg-slate-50/60" data-testid="exempt-row">
                  <td className="px-4 py-2.5 font-mono font-medium text-slate-900">{row.sku}</td>
                  <td className="cell-wrap px-4 py-2.5 text-slate-700">{row.name}</td>
                  <td className="cell-wrap px-4 py-2.5 text-slate-600">{row.reason ?? "—"}</td>
                  <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">
                    {row.created_at}
                    {row.creator && <p className="text-xs text-slate-500">{row.creator}</p>}
                  </td>
                  <td className="px-4 py-2.5">
                    <div className="flex justify-end">
                      {data.can.qc_settings && (
                        <button
                          type="button"
                          className="btn-icon hover:bg-rose-50 hover:text-rose-600"
                          title="Hapus dari daftar"
                          onClick={() =>
                            setPending({
                              options: {
                                title: "Wajibkan scan lagi?",
                                message: `${row.sku} akan kembali wajib di-scan saat QC kemas.`,
                                confirmText: "Hapus dari daftar",
                                variant: "danger",
                              },
                              url: row.delete_url,
                            })
                          }
                        >
                          <TrashIcon className="size-5" />
                        </button>
                      )}
                    </div>
                  </td>
                </tr>
              ))}
              {data.rows.length === 0 && (
                <EmptyState colSpan={5} icon={NoSymbolIcon} title="Semua SKU wajib di-scan" description="Tambahkan SKU yang tidak perlu di-scan saat QC, cth. hadiah atau bahan kemasan." />
              )}
            </tbody>
          </table>
        </div>
        <LogPagination pagination={data.pagination} query={data.query} path="/qc/tanpa-scan" />
      </div>

      <ConfirmDialog options={pending?.options ?? null} onConfirm={destroy} onCancel={cancelPending} busy={busy} />
    </>
  );
}

function SearchForm({ query }: { query: Record<string, string> }) {
  const router = useRouter();

  return (
    <form
      onSubmit={(e) => {
        e.preventDefault();
        const search = String(new FormData(e.currentTarget).get("search") ?? "").trim();
        router.push(`/qc/tanpa-scan${withQuery({}, { search })}`);
      }}
      className="flex flex-col gap-3 border-b border-slate-100 p-4 md:flex-row md:items-center"
    >
      <div className="relative flex-1">
        <MagnifyingGlassIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
        <input type="search" name="search" defaultValue={query.search ?? ""} placeholder="Cari SKU, produk atau alasan..." className="form-input pl-8" />
      </div>
      <div className="flex gap-2">
        <button type="submit" className="btn-secondary">
          <FunnelIcon className="size-5" /> Filter
        </button>
        {query.search && (
          <Link href="/qc/tanpa-scan" className="btn-icon" title="Reset filter">
            <XMarkIcon className="size-5" />
          </Link>
        )}
      </div>
    </form>
  );
}

/** Form tambah: ketik SKU / barcode / nama → pilihan varian dari server (pengganti select data-remote di Blade). */
function AddForm({ data, onAdded }: { data: QcExemptList; onAdded: () => void }) {
  const toast = useToast();
  const [term, setTerm] = useState("");
  const [picked, setPicked] = useState<VariantOption | null>(null);
  const [lookup, setLookup] = useState<{ q: string; rows: VariantOption[] }>({
    q: "",
    rows: [],
  });
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const reasonRef = useRef<HTMLInputElement>(null);
  const query = term.trim();
  const results = picked || query.length < 2 || lookup.q !== query ? [] : lookup.rows;
  const searching = !picked && query.length >= 2 && lookup.q !== query;

  useEffect(() => {
    if (picked || query.length < 2) return;
    const controller = new AbortController();
    const timer = setTimeout(async () => {
      try {
        const rows = await clientApi<VariantOption[]>(`${data.urls.variants}?q=${encodeURIComponent(query)}`, { signal: controller.signal });
        setLookup({ q: query, rows });
      } catch (err) {
        if (!(err instanceof DOMException && err.name === "AbortError")) setLookup({ q: query, rows: [] });
      }
    }, 250);

    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  }, [query, picked, data.urls.variants]);

  const submit = async (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    if (!picked) {
      setError("Pilih varian dari hasil pencarian dulu.");

      return;
    }
    setSaving(true);
    setError(null);
    try {
      const result = await clientApi<ActionResult>(data.urls.store, {
        method: "POST",
        json: {
          product_variant_id: picked.value,
          reason: reasonRef.current?.value.trim() || null,
        },
      });
      toast.push(result.type, result.message);
      setPicked(null);
      setTerm("");
      if (reasonRef.current) reasonRef.current.value = "";
      onAdded();
    } catch (err) {
      setError(err instanceof ClientApiError ? err.message : "Gagal menyimpan.");
    } finally {
      setSaving(false);
    }
  };

  return (
    <form onSubmit={submit} className="card mb-6 grid gap-4 p-4 md:grid-cols-12 md:items-end" data-testid="exempt-form">
      <div className="relative md:col-span-6">
        <label htmlFor="exempt-variant" className="form-label">
          Varian <span className="text-rose-500">*</span>
        </label>
        <input
          id="exempt-variant"
          value={picked ? picked.text : term}
          onChange={(e) => {
            setPicked(null);
            setTerm(e.target.value);
            setError(null);
          }}
          autoComplete="off"
          className={clsx("form-input", picked && "font-medium text-slate-900")}
          placeholder="Ketik SKU, barcode atau nama varian"
        />
        {(results.length > 0 || searching) && (
          <ul className="absolute z-20 mt-1 max-h-64 w-full overflow-auto rounded-lg border border-slate-200 bg-white py-1 text-sm shadow-lg" role="listbox">
            {searching && <li className="px-3 py-2 text-slate-400">Mencari...</li>}
            {results.map((r) => (
              <li key={r.value} role="option" aria-selected={false}>
                <button
                  type="button"
                  className="block w-full px-3 py-2 text-left text-slate-700 hover:bg-slate-50"
                  onClick={() => {
                    setPicked(r);
                    setTimeout(() => reasonRef.current?.focus(), 0);
                  }}
                >
                  {r.text}
                </button>
              </li>
            ))}
            {!searching && results.length === 0 && <li className="px-3 py-2 text-slate-400">Tidak ada varian yang cocok.</li>}
          </ul>
        )}
      </div>
      <div className="md:col-span-5">
        <label htmlFor="exempt-reason" className="form-label">
          Alasan
        </label>
        <input id="exempt-reason" ref={reasonRef} name="reason" maxLength={255} className="form-input" placeholder="cth. hadiah, tidak ada barcode" />
      </div>
      <div className="md:col-span-1">
        <button type="submit" className="btn-primary w-full justify-center" disabled={saving}>
          <PlusIcon className="size-5" /> {saving ? "..." : "Tambah"}
        </button>
      </div>
      {error && (
        <p role="alert" className="text-sm text-rose-600 md:col-span-12">
          {error}
        </p>
      )}
    </form>
  );
}
