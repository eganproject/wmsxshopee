"use client";

import { useEffect, useState } from "react";
import clsx from "clsx";
import { clientApi } from "@/lib/client-api";

export type RemoteOption = { value: number; text: string };

type Props = {
  id: string;
  url: string;
  value: RemoteOption | null;
  onChange: (option: RemoteOption | null) => void;
  placeholder: string;
  className?: string;
  autoFocusResult?: () => void;
};

/**
 * Pengganti select data-remote (Tom Select) di Blade: ketik lalu pilih dari hasil server
 * {value, text}. Pencarian ditunda 250 ms dan dibatalkan bila ketikan berubah.
 */
export function RemoteSelect({ id, url, value, onChange, placeholder, className, autoFocusResult }: Props) {
  const [term, setTerm] = useState("");
  const [lookup, setLookup] = useState<{ q: string; rows: RemoteOption[] }>({ q: "", rows: [] });
  const query = term.trim();
  const results = value || query.length < 2 || lookup.q !== query ? [] : lookup.rows;
  const searching = !value && query.length >= 2 && lookup.q !== query;

  useEffect(() => {
    if (value || query.length < 2) return;
    const controller = new AbortController();
    const timer = setTimeout(async () => {
      try {
        const rows = await clientApi<RemoteOption[]>(`${url}?q=${encodeURIComponent(query)}`, { signal: controller.signal });
        setLookup({ q: query, rows });
      } catch (err) {
        if (!(err instanceof DOMException && err.name === "AbortError")) setLookup({ q: query, rows: [] });
      }
    }, 250);

    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  }, [query, value, url]);

  return (
    <div className="relative">
      <input
        id={id}
        value={value ? value.text : term}
        onChange={(e) => {
          onChange(null);
          setTerm(e.target.value);
        }}
        autoComplete="off"
        className={clsx("form-input", value && "font-medium text-slate-900", className)}
        placeholder={placeholder}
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
                  onChange(r);
                  setTerm("");
                  if (autoFocusResult) setTimeout(autoFocusResult, 0);
                }}
              >
                {r.text}
              </button>
            </li>
          ))}
          {!searching && results.length === 0 && <li className="px-3 py-2 text-slate-400">Tidak ada yang cocok.</li>}
        </ul>
      )}
    </div>
  );
}
