"use client";

import { useEffect, useId, useRef, useState } from "react";
import clsx from "clsx";
import { XMarkIcon } from "@heroicons/react/24/outline";

export type LocalOption = { value: string; text: string; /** Teks tambahan untuk pencarian (SKU, barcode). */ search?: string };

type Props = {
  name?: string;
  value: string;
  options: LocalOption[];
  onChange: (value: string) => void;
  placeholder?: string;
  className?: string;
  invalid?: boolean;
  disabled?: boolean;
  "aria-label"?: string;
  /** Teks pilihan kosong; bila diisi, pilihan "" tampil di atas daftar. */
  emptyText?: string;
};

const LIMIT = 60;

/**
 * Pengganti Tom Select atas daftar pilihan lokal: ketik untuk menyaring, Enter memilih yang pertama,
 * tombol × mengosongkan. Nilai dikirim lewat input tersembunyi `name` supaya ikut FormData.
 */
export function LocalSelect({ name, value, options, onChange, placeholder = "Pilih...", className, invalid, disabled, emptyText, ...rest }: Props) {
  const id = useId();
  const [open, setOpen] = useState(false);
  const [term, setTerm] = useState("");
  const [active, setActive] = useState(0);
  const wrap = useRef<HTMLDivElement>(null);
  const selected = options.find((o) => o.value === value) ?? null;
  const words = term.toLowerCase().split(/\s+/).filter(Boolean);
  const results = (words.length ? options.filter((o) => words.every((w) => `${o.text} ${o.search ?? ""}`.toLowerCase().includes(w))) : options).slice(0, LIMIT);

  useEffect(() => {
    if (!open) return;
    const onDown = (e: MouseEvent) => !wrap.current?.contains(e.target as Node) && setOpen(false);
    document.addEventListener("mousedown", onDown);
    return () => document.removeEventListener("mousedown", onDown);
  }, [open]);

  const pick = (v: string) => {
    onChange(v);
    setTerm("");
    setOpen(false);
  };

  return (
    <div ref={wrap} className={clsx("relative", className)}>
      {name && <input type="hidden" name={name} value={value} />}
      <input
        type="text"
        role="combobox"
        aria-expanded={open}
        aria-controls={`${id}-list`}
        aria-autocomplete="list"
        aria-label={rest["aria-label"]}
        autoComplete="off"
        disabled={disabled}
        className={clsx("form-input pr-8", selected && !open && "font-medium text-slate-900", invalid && "form-input-error")}
        placeholder={selected ? selected.text : placeholder}
        value={open ? term : (selected?.text ?? "")}
        onFocus={() => {
          setOpen(true);
          setActive(0);
        }}
        onChange={(e) => {
          setTerm(e.target.value);
          setActive(0);
          if (!open) setOpen(true);
        }}
        onKeyDown={(e) => {
          if (e.key === "ArrowDown") {
            e.preventDefault();
            setActive((a) => Math.min(a + 1, results.length - 1));
          } else if (e.key === "ArrowUp") {
            e.preventDefault();
            setActive((a) => Math.max(a - 1, 0));
          } else if (e.key === "Enter") {
            e.preventDefault();
            if (open && results[active]) pick(results[active].value);
          } else if (e.key === "Escape") {
            setOpen(false);
            setTerm("");
          } else if (e.key === "Tab") {
            setOpen(false);
            setTerm("");
          }
        }}
      />
      {selected && !disabled && (
        <button type="button" className="absolute top-1/2 right-2 -translate-y-1/2 rounded p-0.5 text-slate-400 hover:text-slate-600" title="Kosongkan" tabIndex={-1} onClick={() => pick("")}>
          <XMarkIcon className="size-4" />
        </button>
      )}
      {open && (
        <ul id={`${id}-list`} role="listbox" className="absolute z-30 mt-1 max-h-64 w-full min-w-56 overflow-auto rounded-lg border border-slate-200 bg-white py-1 text-sm shadow-lg">
          {emptyText && !words.length && (
            <li role="option" aria-selected={value === ""}>
              <button type="button" className="block w-full px-3 py-1.5 text-left text-slate-500 hover:bg-slate-50" onMouseDown={(e) => e.preventDefault()} onClick={() => pick("")}>
                {emptyText}
              </button>
            </li>
          )}
          {results.map((o, i) => (
            <li key={o.value} role="option" aria-selected={o.value === value}>
              <button
                type="button"
                className={clsx("block w-full px-3 py-1.5 text-left", i === active ? "bg-brand-50 text-brand-700" : "text-slate-700 hover:bg-slate-50", o.value === value && "font-medium")}
                onMouseDown={(e) => e.preventDefault()}
                onMouseEnter={() => setActive(i)}
                onClick={() => pick(o.value)}
              >
                {o.text}
              </button>
            </li>
          ))}
          {results.length === 0 && <li className="px-3 py-2 text-slate-400">Tidak ada yang cocok.</li>}
          {results.length === LIMIT && <li className="px-3 py-1.5 text-xs text-slate-400">Menampilkan {LIMIT} pertama, persempit pencarian.</li>}
        </ul>
      )}
    </div>
  );
}
