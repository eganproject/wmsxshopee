"use client";

import { useRef, useState } from "react";
import clsx from "clsx";
import { MagnifyingGlassIcon, QueueListIcon } from "@heroicons/react/24/outline";

type Props = {
  defaultValue: string;
  /** Mulai dalam mode banyak baris; bawaan: ya bila nilai awal berisi baris baru. */
  initialMulti?: boolean;
  placeholder: string;
  multiPlaceholder?: string;
  /** Ikon & padding kecil, mengikuti kotak cari daftar master (ListFilters). */
  compact?: boolean;
  className?: string;
};

export const MULTI_SKU_PLACEHOLDER = "Satu SKU / barcode per baris.";

/** Nilai awal berisi baris baru → kotak banyak baris langsung terbuka. */
export function isMultiValue(value: string | undefined | null): boolean {
  return /[\r\n]/.test(value ?? "");
}

/**
 * Kotak cari satu / banyak baris (tempel banyak SKU sekaligus, gaya Ginee): dipakai semua daftar
 * yang berhubungan dengan produk. Tempel teks berbaris-baris langsung membuka mode banyak.
 */
export function MultiSearch({ defaultValue, initialMulti, placeholder, multiPlaceholder = MULTI_SKU_PLACEHOLDER, compact = false, className }: Props) {
  const [multi, setMulti] = useState(initialMulti ?? isMultiValue(defaultValue));
  const singleRef = useRef<HTMLInputElement>(null);
  const multiRef = useRef<HTMLTextAreaElement>(null);

  const toggle = () => {
    if (singleRef.current && multiRef.current) {
      if (multi)
        singleRef.current.value = multiRef.current.value
          .split(/[\r\n]+/)
          .filter(Boolean)
          .join(", ");
      else
        multiRef.current.value = singleRef.current.value
          .split(/\s*[,;]\s*/)
          .filter(Boolean)
          .join("\n");
    }
    setMulti(!multi);
    setTimeout(() => (multi ? singleRef.current : multiRef.current)?.focus(), 0);
  };

  return (
    <div className={clsx("relative flex-1", className)} data-testid="multi-search">
      {!multi && (
        <MagnifyingGlassIcon
          className={clsx("pointer-events-none absolute text-slate-400", compact ? "top-1/2 left-2.5 size-4 -translate-y-1/2" : "top-2.5 left-3.5 size-5")}
        />
      )}
      <input
        ref={singleRef}
        type="search"
        name="search"
        defaultValue={multi ? "" : defaultValue}
        disabled={multi}
        className={clsx("form-input pr-9", compact ? "pl-8" : "pl-11", multi && "hidden")}
        placeholder={placeholder}
        onPaste={(e) => {
          const text = e.clipboardData.getData("text");
          if (/[\r\n]/.test(text.trim())) {
            e.preventDefault();
            setMulti(true);
            setTimeout(() => {
              if (multiRef.current) {
                multiRef.current.value = text.trim();
                multiRef.current.focus();
              }
            }, 0);
          }
        }}
      />
      <textarea
        ref={multiRef}
        name="search"
        rows={4}
        defaultValue={multi ? defaultValue : ""}
        disabled={!multi}
        className={clsx("form-input pr-9 font-mono text-xs", !multi && "hidden")}
        placeholder={`${multiPlaceholder} Ctrl+Enter untuk cari.`}
        onKeyDown={(e) => {
          if ((e.ctrlKey || e.metaKey) && e.key === "Enter") {
            e.preventDefault();
            e.currentTarget.form?.requestSubmit();
          }
        }}
      />
      <button
        type="button"
        className="absolute top-1.5 right-1.5 rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-700 dark:hover:text-slate-200"
        title={multi ? "Kembali ke cari satu" : "Cari banyak sekaligus (satu per baris)"}
        aria-label={multi ? "Kembali ke cari satu" : "Cari banyak sekaligus"}
        onClick={toggle}
      >
        <QueueListIcon className="size-4" />
      </button>
    </div>
  );
}
