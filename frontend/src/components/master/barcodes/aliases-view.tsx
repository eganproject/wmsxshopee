"use client";

import { useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import { ArrowDownTrayIcon, ArrowUpTrayIcon, PlusIcon, QrCodeIcon } from "@heroicons/react/24/outline";
import type { BarcodeAliasList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { useToast } from "@/components/ui/toast";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { RemoteSelect, type RemoteOption } from "@/components/ui/remote-select";
import { DeleteButton, ListFilters, ListFooter } from "@/components/master/list-tools";

const PATH = "/master/barcodes";

type Result = { type: "success" | "error" | "warning" | "info"; message: string };

/** Form tambah barcode alias: varian (pencarian server), barcode, catatan. Setelah tersimpan daftar dimuat ulang. */
function AddAliasForm({ lookupUrl }: { lookupUrl: string }) {
  const router = useRouter();
  const toast = useToast();
  const [, startTransition] = useTransition();
  const [variant, setVariant] = useState<RemoteOption | null>(null);
  const [barcode, setBarcode] = useState("");
  const [notes, setNotes] = useState("");
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [busy, setBusy] = useState(false);

  const submit = async (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    setBusy(true);
    setErrors({});
    try {
      const result = await clientApi<Result>("/api/master/barcodes", { method: "POST", json: { product_variant_id: variant?.value ?? null, barcode, notes: notes || null } });
      toast.push(result.type, result.message);
      setVariant(null);
      setBarcode("");
      setNotes("");
      startTransition(() => router.refresh());
    } catch (err) {
      if (err instanceof ClientApiError && err.status === 422) setErrors(err.errors);
      else toast.push("error", err instanceof Error ? err.message : "Gagal menyimpan barcode.");
    } finally {
      setBusy(false);
    }
  };

  const error = (field: string) => errors[field]?.[0];

  return (
    <form onSubmit={submit} className="card mb-6 grid gap-4 p-4 md:grid-cols-12 md:items-end" data-testid="alias-form">
      <div className="md:col-span-5">
        <label htmlFor="alias_variant" className="form-label">
          Varian <span className="text-rose-500">*</span>
        </label>
        <RemoteSelect
          id="alias_variant"
          url={lookupUrl}
          value={variant}
          onChange={setVariant}
          placeholder="Ketik SKU, barcode atau nama varian"
          className={error("product_variant_id") && "border-rose-400"}
        />
        {error("product_variant_id") && <p className="form-error mt-1 text-xs text-rose-600">{error("product_variant_id")}</p>}
      </div>
      <div className="md:col-span-3">
        <label htmlFor="alias_barcode" className="form-label">
          Barcode Alias <span className="text-rose-500">*</span> <Hint text="Huruf, angka, - dan _ (maks. 50). Tidak boleh sama dengan SKU, barcode utama, paket, atau alias lain." />
        </label>
        <input
          id="alias_barcode"
          name="barcode"
          value={barcode}
          onChange={(e) => setBarcode(e.target.value)}
          required
          maxLength={50}
          autoComplete="off"
          className={`form-input font-mono ${error("barcode") ? "border-rose-400" : ""}`}
          placeholder="Scan barcode"
        />
        {error("barcode") && (
          <p className="mt-1 text-xs text-rose-600" data-testid="barcode-error">
            {error("barcode")}
          </p>
        )}
      </div>
      <div className="md:col-span-3">
        <label htmlFor="alias_notes" className="form-label">
          Catatan
        </label>
        <input id="alias_notes" name="notes" value={notes} onChange={(e) => setNotes(e.target.value)} maxLength={255} className="form-input" placeholder="cth. barcode supplier B" />
        {error("notes") && <p className="mt-1 text-xs text-rose-600">{error("notes")}</p>}
      </div>
      <div className="md:col-span-1">
        <button type="submit" className="btn-primary w-full justify-center" disabled={busy}>
          <PlusIcon className="size-5" /> {busy ? "..." : "Tambah"}
        </button>
      </div>
    </form>
  );
}

export function BarcodeAliasesView({ data }: { data: BarcodeAliasList }) {
  const { query, can } = data;

  return (
    <>
      {can.edit && <AddAliasForm lookupUrl="/api/master/barcodes/lookup" />}
      <div className="card">
        <ListFilters path={PATH} search={query.search ?? ""} placeholder="Cari barcode, SKU atau nama produk..." filtered={data.filtered} multi />
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className="h-8 px-4 py-0 font-normal">Barcode Alias</th>
                <th className="h-8 px-4 py-0 font-normal">SKU</th>
                <th className="h-8 px-4 py-0 font-normal">Produk / Varian</th>
                <th className="h-8 px-4 py-0 font-normal">
                  <span className="whitespace-nowrap">
                    Barcode Utama <Hint text="Barcode di Master Produk. Alias adalah barcode tambahan selain ini." />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 font-normal">Catatan</th>
                <th className="h-8 px-4 py-0 font-normal">Ditambahkan</th>
                <th className="h-8 px-4 py-0 text-right font-normal">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {data.rows.map((alias) => (
                <tr key={alias.id} className="hover:bg-slate-50/60" data-testid="alias-row">
                  <td className="px-4 py-2.5 font-mono font-medium text-slate-900">{alias.barcode}</td>
                  <td className="px-4 py-2.5 font-mono text-slate-700">{alias.sku}</td>
                  <td className="cell-wrap px-4 py-2.5 text-slate-700">{alias.name}</td>
                  <td className="px-4 py-2.5 font-mono text-slate-500">{alias.primary_barcode ?? "—"}</td>
                  <td className="cell-wrap px-4 py-2.5 text-slate-600">{alias.notes ?? "—"}</td>
                  <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">
                    {alias.created_at}
                    {alias.creator && <p className="text-xs text-slate-500">{alias.creator}</p>}
                  </td>
                  <td className="px-4 py-2.5">
                    <div className="flex justify-end">
                      {can.edit && (
                        <DeleteButton
                          url={`/api/master/barcodes/${alias.id}`}
                          title="Hapus barcode alias?"
                          message={`Barcode ${alias.barcode} tidak akan dikenali lagi sebagai ${alias.sku ?? "-"}.`}
                        />
                      )}
                    </div>
                  </td>
                </tr>
              ))}
              {data.rows.length === 0 && (
                <EmptyState colSpan={7} icon={QrCodeIcon} title="Belum ada barcode alias" description="Tambahkan barcode tambahan untuk SKU yang punya lebih dari satu barcode (cth. beda supplier)." />
              )}
            </tbody>
          </table>
        </div>
        {data.pagination.last_page > 1 && (
          <ListFooter>
            <Pagination {...data.pagination} current={data.pagination.current_page} last={data.pagination.last_page} href={(page) => `${PATH}${withQuery(query, { page: String(page) })}`} />
          </ListFooter>
        )}
      </div>
    </>
  );
}

/** Tombol Ekspor + Impor (impor tetap halaman Blade). */
export function BarcodeAliasButtons({ data }: { data: BarcodeAliasList }) {
  return (
    <>
      <a href={data.urls.export} className="btn-secondary">
        <ArrowDownTrayIcon className="size-5" /> Ekspor
      </a>
      {data.can.edit && (
        <a href={data.urls.import} className="btn-secondary">
          <ArrowUpTrayIcon className="size-5" /> Impor
        </a>
      )}
    </>
  );
}
