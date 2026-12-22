"use client";

import { useEffect, useState } from "react";
import { LinkIcon, PlusIcon, SparklesIcon } from "@heroicons/react/24/outline";
import type { OrderDetail } from "@/lib/types";
import { clientApi } from "@/lib/client-api";

type Mapping = NonNullable<OrderDetail["sku_mapping"]>;
type Target = { value: string; text: string };

type Props = {
  mapping: Mapping;
  busy: boolean;
  onMap: (mappingId: number, target: string) => void;
};

/** Kartu "SKU marketplace belum terhubung": saran produk mirip + pencarian produk / paket Optima. */
export function SkuMappingCard({ mapping, busy, onMap }: Props) {
  return (
    <div id="sku-mapping" className="card mb-6 scroll-mt-20 border-amber-200" data-testid="sku-mapping-card">
      <div className="flex flex-wrap items-center justify-between gap-2 border-b border-amber-100 bg-amber-50/60 px-5 py-3">
        <h2 className="flex items-center gap-2 font-semibold text-amber-900">
          <LinkIcon className="size-5" /> SKU {mapping.platform_label} belum terhubung ({mapping.rows.length})
        </h2>
        <p className="text-sm text-amber-800">Pilih produk Optima yang sesuai. Setelah semua SKU terhubung, pesanan dikonfirmasi otomatis.</p>
      </div>
      <div className="divide-y divide-slate-100">
        {mapping.rows.map((row) => (
          <div key={row.mapping_id} className="grid gap-4 px-5 py-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)]">
            <div className="min-w-0">
              <p className="font-mono text-sm font-medium text-slate-900">{row.sku}</p>
              <p className="text-sm text-slate-600">
                {row.name}
                {row.variation ? ` · ${row.variation}` : ""}
              </p>
              <p className="text-xs text-slate-500">Dipesan {row.qty} pcs</p>
            </div>
            <div className="space-y-3">
              {mapping.can_map ? (
                <>
                  {row.suggestions.length > 0 && (
                    <div>
                      <p className="mb-1.5 text-xs font-medium tracking-wide text-slate-500 uppercase">Saran produk mirip</p>
                      <div className="flex flex-wrap gap-2">
                        {row.suggestions.map((s) => (
                          <button key={s.target} type="button" className="btn-secondary text-left text-sm" title={`Petakan ${row.sku} ke ${s.label}`} disabled={busy} onClick={() => onMap(row.mapping_id, s.target)}>
                            <SparklesIcon className="size-4 text-amber-500" /> {s.label}
                          </button>
                        ))}
                      </div>
                    </div>
                  )}
                  <TargetSearch lookupUrl={mapping.lookup_url} sku={row.sku} busy={busy} onPick={(target) => onMap(row.mapping_id, target)} />
                </>
              ) : (
                <p className="text-sm text-slate-500">Minta admin dengan hak pemetaan SKU {mapping.platform_label} untuk menghubungkan SKU ini.</p>
              )}
              {row.create_product_url && (
                <p className="text-sm text-slate-600">
                  Produknya belum ada di Optima?{" "}
                  <a href={row.create_product_url} className="inline-flex items-center gap-1 font-medium text-sky-700 hover:underline">
                    <PlusIcon className="size-4" /> Buat produk baru dengan SKU {row.sku}
                  </a>
                </p>
              )}
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}

/** Pencarian SKU / nama produk / paket Optima (pengganti Tom Select data-remote). */
function TargetSearch({ lookupUrl, sku, busy, onPick }: { lookupUrl: string; sku: string; busy: boolean; onPick: (target: string) => void }) {
  const [term, setTerm] = useState("");
  const [found, setFound] = useState<{ q: string; rows: Target[] } | null>(null);
  const [selected, setSelected] = useState<Target | null>(null);
  const q = term.trim();
  const active = q.length >= 2;
  const results = found?.q === q ? found.rows : null;
  const searching = active && results === null;

  useEffect(() => {
    if (q.length < 2) return;
    let cancelled = false;
    const timer = setTimeout(() => {
      clientApi<Target[]>(`${lookupUrl}?q=${encodeURIComponent(q)}`)
        .then((rows) => !cancelled && setFound({ q, rows }))
        .catch(() => !cancelled && setFound({ q, rows: [] }));
    }, 250);

    return () => {
      cancelled = true;
      clearTimeout(timer);
    };
  }, [q, lookupUrl]);

  return (
    <form
      className="flex flex-col gap-2 sm:flex-row sm:items-start"
      onSubmit={(e) => {
        e.preventDefault();
        if (selected) onPick(selected.value);
      }}
    >
      <div className="relative min-w-0 flex-1">
        {selected ? (
          <div className="form-input flex items-center justify-between gap-2">
            <span className="truncate">{selected.text}</span>
            <button type="button" className="text-xs text-slate-500 hover:text-slate-700" onClick={() => setSelected(null)}>
              Ganti
            </button>
          </div>
        ) : (
          <>
            <input
              className="form-input"
              value={term}
              onChange={(e) => setTerm(e.target.value)}
              placeholder="Cari SKU / nama produk / paket Optima"
              aria-label={`Produk Optima untuk ${sku}`}
              autoComplete="off"
            />
            {active && (
              <ul className="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white py-1 text-sm shadow-lg" role="listbox">
                {searching && <li className="px-3 py-1.5 text-slate-500">Mencari...</li>}
                {results && results.length === 0 && <li className="px-3 py-1.5 text-slate-500">Tidak ada produk / paket yang cocok.</li>}
                {results &&
                  results.map((row) => (
                    <li key={row.value} role="option" aria-selected={false}>
                      <button
                        type="button"
                        className="w-full px-3 py-1.5 text-left hover:bg-slate-50"
                        onClick={() => {
                          setSelected(row);
                          setTerm("");
                        }}
                      >
                        {row.text}
                      </button>
                    </li>
                  ))}
              </ul>
            )}
          </>
        )}
      </div>
      <button type="submit" className="btn-primary shrink-0" disabled={busy || !selected}>
        <LinkIcon className="size-5" /> Petakan
      </button>
    </form>
  );
}
