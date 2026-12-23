"use client";

import { useEffect, useState } from "react";
import clsx from "clsx";
import { clientApi } from "@/lib/client-api";

export type TargetOption = { value: string; text: string };

type Props = {
  lookupUrl: string;
  value: TargetOption | null;
  onChange: (target: TargetOption | null) => void;
  placeholder?: string;
  ariaLabel: string;
  className?: string;
  disabled?: boolean;
  emptyLabel?: string;
};

/**
 * Pencarian SKU Optima (varian "variant:ID" / paket "bundle:ID"), pengganti Tom Select
 * data-remote di Blade. Nilai terpilih tampil sebagai kotak dengan tombol Ganti / Kosongkan.
 */
export function TargetSearch({ lookupUrl, value, onChange, placeholder = "Cari SKU / nama varian / paket", ariaLabel, className, disabled = false, emptyLabel = "Kosongkan" }: Props) {
  const [term, setTerm] = useState("");
  const [editing, setEditing] = useState(false);
  const [found, setFound] = useState<{ q: string; rows: TargetOption[] } | null>(null);
  const q = term.trim();
  const active = q.length >= 2;
  const results = found?.q === q ? found.rows : null;
  const searching = active && results === null;

  useEffect(() => {
    if (q.length < 2) return;
    let cancelled = false;
    const timer = setTimeout(() => {
      clientApi<TargetOption[]>(`${lookupUrl}?q=${encodeURIComponent(q)}`)
        .then((rows) => !cancelled && setFound({ q, rows }))
        .catch(() => !cancelled && setFound({ q, rows: [] }));
    }, 250);

    return () => {
      cancelled = true;
      clearTimeout(timer);
    };
  }, [q, lookupUrl]);

  if (value && !editing) {
    return (
      <div className={clsx("form-input flex items-center justify-between gap-2", className)} data-testid="target-selected">
        <span className="truncate font-medium text-slate-900">{value.text}</span>
        <span className="flex shrink-0 gap-2 text-xs">
          <button type="button" className="text-slate-500 hover:text-slate-700" disabled={disabled} onClick={() => setEditing(true)}>
            Ganti
          </button>
          <button type="button" className="text-slate-500 hover:text-rose-600" disabled={disabled} onClick={() => onChange(null)}>
            {emptyLabel}
          </button>
        </span>
      </div>
    );
  }

  return (
    <div className={clsx("relative", className)}>
      <input
        className="form-input"
        value={term}
        onChange={(e) => setTerm(e.target.value)}
        onBlur={() => setTimeout(() => value && setEditing(false), 200)}
        placeholder={placeholder}
        aria-label={ariaLabel}
        autoComplete="off"
        disabled={disabled}
        autoFocus={editing}
      />
      {active && (
        <ul className="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white py-1 text-sm shadow-lg" role="listbox">
          {searching && <li className="px-3 py-1.5 text-slate-500">Mencari...</li>}
          {results && results.length === 0 && <li className="px-3 py-1.5 text-slate-500">Tidak ada produk / paket yang cocok.</li>}
          {results?.map((row) => (
            <li key={row.value} role="option" aria-selected={false}>
              <button
                type="button"
                className="w-full px-3 py-1.5 text-left hover:bg-slate-50"
                onMouseDown={(e) => e.preventDefault()}
                onClick={() => {
                  setTerm("");
                  setEditing(false);
                  onChange(row);
                }}
              >
                {row.text}
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
