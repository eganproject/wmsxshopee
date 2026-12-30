"use client";

import { useCallback, useEffect, useRef, useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import { ArrowDownTrayIcon, CheckBadgeIcon, CheckCircleIcon, CheckIcon } from "@heroicons/react/24/outline";
import type { BarcodeMissList, BarcodeMissRow, Option } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { useToast } from "@/components/ui/toast";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { AppLink } from "@/components/ui/app-link";
import { RemoteSelect, type RemoteOption } from "@/components/ui/remote-select";
import { ListFilters, ListFooter } from "@/components/master/list-tools";
import { SelectInput } from "@/components/ui/select-input";

const PATH = "/master/barcodes/tidak-dikenali";

type Result = { type: "success" | "error" | "warning" | "info"; message: string };

/** Modal "Selesaikan {kode}": jadikan alias varian (pilih varian), master data dibetulkan, atau diabaikan; plus catatan. */
function ResolveModal({ miss, resolutions, lookupUrl, onClose }: { miss: BarcodeMissRow; resolutions: Option[]; lookupUrl: string; onClose: () => void }) {
  const router = useRouter();
  const toast = useToast();
  const [, startTransition] = useTransition();
  const [resolution, setResolution] = useState(resolutions[0]?.value ?? "alias");
  const [variant, setVariant] = useState<RemoteOption | null>(null);
  const [note, setNote] = useState("");
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [busy, setBusy] = useState(false);
  const firstRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    firstRef.current?.focus();
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && !busy && onClose();
    document.addEventListener("keydown", onKey);

    return () => document.removeEventListener("keydown", onKey);
  }, [busy, onClose]);

  const submit = async (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    setBusy(true);
    setErrors({});
    try {
      const result = await clientApi<Result>(`/api/master/barcodes/misses/${miss.id}/resolve`, {
        method: "POST",
        json: { resolution, product_variant_id: resolution === "alias" ? (variant?.value ?? null) : null, resolution_note: note || null },
      });
      toast.push(result.type, result.message);
      if (result.type === "success") {
        onClose();
        startTransition(() => router.refresh());
      }
    } catch (err) {
      if (err instanceof ClientApiError && err.status === 422) setErrors(err.errors);
      else toast.push("error", err instanceof Error ? err.message : "Gagal menyimpan.");
    } finally {
      setBusy(false);
    }
  };

  const error = (field: string) => errors[field]?.[0];

  return (
    <div className="fixed inset-0 z-[85] flex items-center justify-center bg-slate-900/40 p-4" onClick={() => !busy && onClose()}>
      <form
        role="dialog"
        aria-modal="true"
        aria-labelledby="resolve-title"
        className="w-full max-w-lg rounded-xl border border-slate-200 bg-white p-5 shadow-xl"
        data-testid="resolve-modal"
        onClick={(e) => e.stopPropagation()}
        onSubmit={submit}
      >
        <h2 id="resolve-title" className="text-base font-semibold text-slate-900">
          Selesaikan <span className="font-mono">{miss.code}</span>
        </h2>
        <div className="mt-4 space-y-2 text-sm">
          {resolutions.map((r, i) => (
            <label key={r.value} className="flex items-center gap-2">
              <input
                ref={i === 0 ? firstRef : undefined}
                type="radio"
                name="resolution"
                value={r.value}
                checked={resolution === r.value}
                onChange={() => setResolution(r.value)}
                className="accent-slate-900"
              />{" "}
              {r.label}
            </label>
          ))}
          {error("resolution") && <p className="text-xs text-rose-600">{error("resolution")}</p>}
        </div>
        {resolution === "alias" && (
          <div className="mt-4">
            <label htmlFor="miss_variant" className="form-label">
              Varian pemilik barcode <span className="text-rose-500">*</span>
            </label>
            <RemoteSelect
              id="miss_variant"
              url={lookupUrl}
              value={variant}
              onChange={setVariant}
              placeholder="Ketik SKU atau nama varian"
              className={error("product_variant_id") && "border-rose-400"}
            />
            {error("product_variant_id") && (
              <p className="mt-1 text-xs text-rose-600" data-testid="variant-error">
                {error("product_variant_id")}
              </p>
            )}
          </div>
        )}
        <div className="mt-4">
          <label htmlFor="miss_note" className="form-label">
            Catatan
          </label>
          <input id="miss_note" value={note} onChange={(e) => setNote(e.target.value)} maxLength={255} className="form-input" placeholder="cth. barcode baru dari supplier" />
          {error("resolution_note") && <p className="mt-1 text-xs text-rose-600">{error("resolution_note")}</p>}
        </div>
        <div className="mt-5 flex justify-end gap-2">
          <button type="button" className="btn-secondary" onClick={onClose} disabled={busy}>
            Batal
          </button>
          <button type="submit" className="btn-primary" disabled={busy}>
            <CheckIcon className="size-5" /> {busy ? "Menyimpan..." : "Simpan"}
          </button>
        </div>
      </form>
    </div>
  );
}

export function BarcodeMissesView({ data }: { data: BarcodeMissList }) {
  const { query, can } = data;
  const [active, setActive] = useState<BarcodeMissRow | null>(null);
  const close = useCallback(() => setActive(null), []);

  return (
    <div className="card">
      <ListFilters path={PATH} search={query.search ?? ""} placeholder="Cari kode..." filtered={data.filtered}>
        <SelectInput name="status" defaultValue={data.status} className="form-input md:w-44" aria-label="Status">
          {data.options.statuses.map((o) => (
            <option key={o.value} value={o.value}>
              {o.label}
            </option>
          ))}
        </SelectInput>
        <SelectInput name="context" defaultValue={query.context ?? ""} className="form-input md:w-48" aria-label="Tempat scan">
          <option value="">Semua tempat scan</option>
          {data.options.contexts.map((o) => (
            <option key={o.value} value={o.value}>
              {o.label}
            </option>
          ))}
        </SelectInput>
      </ListFilters>
      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
            <tr>
              <th className="h-8 px-4 py-0 font-normal">Kode</th>
              <th className="h-8 px-4 py-0 font-normal">
                <span className="whitespace-nowrap">
                  Tempat Scan <Hint text="Halaman terakhir tempat kode ini di-scan." />
                </span>
              </th>
              <th className="h-8 px-4 py-0 text-right font-normal">
                <span className="whitespace-nowrap">
                  Di-scan <Hint text="Berapa kali kode ini di-scan sejak pertama tercatat." />
                </span>
              </th>
              <th className="h-8 px-4 py-0 font-normal">Terakhir</th>
              <th className="h-8 px-4 py-0 font-normal">Gudang / Pesanan</th>
              <th className="h-8 px-4 py-0 font-normal">Status</th>
              <th className="h-8 px-4 py-0 text-right font-normal">Aksi</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {data.rows.map((miss) => (
              <tr key={miss.id} className="hover:bg-slate-50/60" data-testid="miss-row">
                <td className="px-4 py-2.5 font-mono font-medium text-slate-900">{miss.code}</td>
                <td className="px-4 py-2.5 text-slate-700">{miss.context}</td>
                <td className="px-4 py-2.5 text-right tabular-nums text-slate-700">{num(miss.scan_count)}×</td>
                <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">
                  {miss.last_seen_at}
                  {miss.user && <p className="text-xs text-slate-500">{miss.user}</p>}
                </td>
                <td className="px-4 py-2.5 text-slate-600">
                  {miss.warehouse ?? "—"}
                  {miss.order && (
                    <p className="font-mono text-xs">
                      {miss.order.url ? (
                        <AppLink href={miss.order.url} className="text-brand-700 hover:underline">
                          {miss.order.number}
                        </AppLink>
                      ) : (
                        miss.order.number
                      )}
                    </p>
                  )}
                </td>
                <td className="cell-wrap px-4 py-2.5">
                  {miss.resolution ? (
                    <>
                      <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">
                        <CheckIcon className="size-3.5" /> {miss.resolution.label}
                      </span>
                      <p className="mt-0.5 text-xs text-slate-500">
                        {miss.resolution.by} · {miss.resolution.at}
                        {miss.resolution.note ? ` · ${miss.resolution.note}` : ""}
                      </p>
                    </>
                  ) : (
                    <span className="inline-flex items-center gap-1 rounded-full bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-700">Belum selesai</span>
                  )}
                </td>
                <td className="px-4 py-2.5 text-right">
                  {!miss.resolved && can.edit && (
                    <button type="button" className="btn-secondary" onClick={() => setActive(miss)}>
                      <CheckCircleIcon className="size-5" /> Selesaikan
                    </button>
                  )}
                </td>
              </tr>
            ))}
            {data.rows.length === 0 && <EmptyState colSpan={7} icon={CheckBadgeIcon} title="Tidak ada barcode tidak dikenali" description="Semua kode yang di-scan sudah dikenali sistem." />}
          </tbody>
        </table>
      </div>
      {data.pagination.last_page > 1 && (
        <ListFooter>
          <Pagination {...data.pagination} current={data.pagination.current_page} last={data.pagination.last_page} href={(page) => `${PATH}${withQuery(query, { page: String(page) })}`} />
        </ListFooter>
      )}
      {active && <ResolveModal miss={active} resolutions={data.options.resolutions} lookupUrl="/api/master/barcodes/lookup" onClose={close} />}
    </div>
  );
}

export function BarcodeMissButtons({ data }: { data: BarcodeMissList }) {
  return (
    <a href={data.urls.export} className="btn-secondary">
      <ArrowDownTrayIcon className="size-5" /> Ekspor
    </a>
  );
}
