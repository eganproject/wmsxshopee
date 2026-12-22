"use client";

import { useRef, useState } from "react";
import clsx from "clsx";
import { MagnifyingGlassIcon, QueueListIcon } from "@heroicons/react/24/outline";

type Props = { defaultValue: string; initialMulti: boolean; placeholder: string; multiPlaceholder: string };

/** Kotak cari satu / banyak baris (tempel banyak SKU sekaligus), sama dengan halaman Pesanan dan Stok Blade. */
export function MultiSearch({ defaultValue, initialMulti, placeholder, multiPlaceholder }: Props) {
  const [multi, setMulti] = useState(initialMulti);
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
    <div className="relative flex-1">
      {!multi && <MagnifyingGlassIcon className="pointer-events-none absolute top-2.5 left-3.5 size-5 text-slate-400" />}
      <input
        ref={singleRef}
        type="search"
        name="search"
        defaultValue={multi ? "" : defaultValue}
        disabled={multi}
        className={clsx("form-input pr-9 pl-11", multi && "hidden")}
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
        className="absolute top-1.5 right-1.5 rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
        title={multi ? "Kembali ke cari satu" : "Cari banyak sekaligus (satu per baris)"}
        onClick={toggle}
      >
        <QueueListIcon className="size-4" />
      </button>
    </div>
  );
}
