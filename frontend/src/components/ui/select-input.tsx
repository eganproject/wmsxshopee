"use client";

import { Children, Fragment, isValidElement, useId, useRef, useState, type ReactNode, type SelectHTMLAttributes } from "react";
import ReactSelect, { type ClassNamesConfig, type GroupBase, type MultiValue, type SingleValue } from "react-select";
import clsx from "clsx";
import { useMounted } from "@/lib/use-mounted";

type Option = { value: string; label: string; disabled?: boolean };
type Group = { label: string; options: Option[] };

export type SelectInputProps = Omit<SelectHTMLAttributes<HTMLSelectElement>, "value" | "defaultValue" | "children"> & {
  value?: string | number | readonly string[] | null;
  defaultValue?: string | number | readonly string[] | null;
  /** Pilihan dalam bentuk <option> / <optgroup>, persis seperti <select> biasa. */
  children: ReactNode;
  /** Teks saat belum ada pilihan; bawaan: label <option value="">. */
  placeholder?: string;
};

function text(node: ReactNode): string {
  if (node === null || node === undefined || typeof node === "boolean") return "";
  if (typeof node === "string" || typeof node === "number") return String(node);
  if (Array.isArray(node)) return node.map(text).join("");
  if (isValidElement<{ children?: ReactNode }>(node)) return text(node.props.children);
  return "";
}

/** Baca <option>/<optgroup> menjadi daftar pilihan untuk react-select. */
function parse(children: ReactNode): (Option | Group)[] {
  const out: (Option | Group)[] = [];
  Children.forEach(children, (child) => {
    if (!isValidElement(child)) return;
    if (child.type === "option") {
      const p = child.props as { value?: string | number; children?: ReactNode; disabled?: boolean };
      const label = text(p.children);
      out.push({ value: String(p.value ?? label), label, disabled: p.disabled });
    } else if (child.type === "optgroup") {
      const p = child.props as { label?: string; children?: ReactNode };
      out.push({ label: p.label ?? "", options: parse(p.children).filter((o): o is Option => "value" in o) });
    } else if (child.type === Fragment) {
      out.push(...parse((child.props as { children?: ReactNode }).children));
    }
  });
  return out;
}

const flat = (list: (Option | Group)[]): Option[] => list.flatMap((o) => ("options" in o ? o.options : [o]));

/* Kelas Tailwind untuk react-select (mode unstyled) mengikuti tema ERPNext: kotak = form-input, menu = kartu putih. */
const classNames = (invalid: boolean, multiple: boolean): ClassNamesConfig<Option, boolean, GroupBase<Option>> => ({
  control: ({ isFocused, isDisabled }) =>
    clsx(
      "form-input flex! cursor-pointer flex-wrap items-center gap-1 pr-7! transition-none",
      multiple && "py-1!",
      isFocused && "border-slate-300! bg-white! shadow-sm",
      isDisabled && "cursor-not-allowed bg-slate-50! text-slate-500",
      invalid && "form-input-error",
    ),
  valueContainer: () => clsx("flex flex-1 flex-wrap items-center gap-1 overflow-hidden", multiple ? "py-0" : ""),
  placeholder: () => "truncate text-slate-400",
  singleValue: ({ isDisabled }) => clsx("truncate", isDisabled ? "text-slate-500" : "text-slate-900"),
  input: () => "m-0 p-0 text-slate-900 [&>input]:min-w-0! [&>input]:focus:ring-0",
  multiValue: () => "inline-flex items-center gap-0.5 rounded-md bg-white py-0.5 pr-0.5 pl-1.5 text-xs text-slate-800 shadow-xs ring-1 ring-slate-200",
  multiValueLabel: () => "truncate",
  multiValueRemove: () => "inline-flex size-4 items-center justify-center rounded text-slate-400 hover:bg-slate-100 hover:text-slate-700",
  indicatorsContainer: () => "absolute inset-y-0 right-0 flex items-center pr-2",
  clearIndicator: () => "flex size-5 cursor-pointer items-center justify-center rounded text-slate-400 hover:text-slate-700",
  dropdownIndicator: ({ hasValue, isDisabled }) => clsx("flex size-5 items-center justify-center text-slate-400", hasValue && !isDisabled && "group-hover/select:hidden"),
  menuPortal: () => "z-[100]!",
  menu: () => "mt-1 overflow-hidden rounded-lg border border-slate-200 bg-white text-sm text-slate-800 shadow-lg dark:shadow-black/40",
  menuList: () => "max-h-64 overflow-y-auto overscroll-contain p-1",
  group: () => "py-1",
  groupHeading: () => "px-2.5 pb-1 text-xs font-semibold text-slate-400 uppercase",
  option: ({ isFocused, isSelected, isDisabled }) =>
    clsx(
      "cursor-pointer rounded-md px-2.5 py-1.5",
      isFocused && "bg-slate-100 text-slate-900",
      isSelected && "font-medium text-slate-900 after:float-right after:text-slate-500 after:content-['✓']",
      isDisabled && "cursor-not-allowed opacity-50",
    ),
  noOptionsMessage: () => "px-2.5 py-1.5 text-slate-400",
});

/**
 * Pengganti <select class="form-input">: tampilan dan perilaku sama dengan Tom Select di Blade
 * (bisa dicari, tombol kosongkan, menu ditempel ke <body> agar tidak terpotong tabel).
 *
 * Dipakai persis seperti <select>: anak-anaknya tetap <option>, `name`, `value`/`defaultValue`,
 * `onChange(e)` dengan `e.target.value` dan `e.currentTarget.form`. Di balik layar ada <select hidden>
 * asli yang memegang nilai, jadi FormData, `form.elements.namedItem(name)`, dan `instanceof HTMLSelectElement`
 * tetap berlaku untuk kode yang sudah ada. Atribut `required` dipasang pada input react-select
 * (bukan <select hidden>) supaya validasi bawaan browser masih bisa menampilkan pesannya.
 * Catatan: kotak ketik react-select memakai `id`, jadi `namedItem(name)` hanya tunggal bila id ≠ name.
 */
export function SelectInput({ value, defaultValue, children, placeholder, className, onChange, multiple, disabled, id, name, required, title, "aria-label": ariaLabel, ...rest }: SelectInputProps) {
  const instanceId = useId();
  const native = useRef<HTMLSelectElement>(null);
  const [inner, setInner] = useState<string[]>(() => toList(defaultValue));
  const portal = useMounted() ? document.body : null;

  const controlled = value !== undefined;
  const current = controlled ? toList(value) : inner;
  const groups = parse(children);
  const all = flat(groups);
  const empty = all.find((o) => o.value === "");
  const options = groups.map((g) => ("options" in g ? { ...g, options: g.options.filter((o) => o.value !== "") } : g)).filter((g) => "options" in g || g.value !== "");
  const selected = all.filter((o) => current.includes(o.value) && o.value !== "");
  const invalid = /\bform-input-error\b/.test(className ?? "");
  const box = (className ?? "").replace(/\bform-input(-error)?\b/g, "").trim();

  const commit = (next: string[]) => {
    const el = native.current;
    if (!controlled) setInner(next);
    if (!el) return;
    // Nilai masuk ke <select> asli lalu event change asli dikirim, supaya onChange/onChange form React ikut jalan.
    if (multiple) for (const o of Array.from(el.options)) o.selected = next.includes(o.value);
    else el.value = next[0] ?? "";
    el.dispatchEvent(new Event("change", { bubbles: true }));
  };

  return (
    <div className={clsx("group/select relative", box)} title={title}>
      <select
        ref={native}
        hidden
        tabIndex={-1}
        aria-hidden
        id={id ? `${id}-native` : undefined}
        name={name}
        multiple={multiple}
        disabled={disabled}
        value={multiple ? current : (current[0] ?? "")}
        onChange={(e) => {
          if (!controlled) setInner(multiple ? Array.from(e.currentTarget.selectedOptions, (o) => o.value) : [e.currentTarget.value]);
          onChange?.(e);
        }}
        {...rest}
      >
        {children}
      </select>
      <ReactSelect<Option, boolean, GroupBase<Option>>
        instanceId={instanceId}
        inputId={id}
        name={undefined}
        aria-label={ariaLabel}
        unstyled
        classNames={classNames(invalid, Boolean(multiple))}
        options={options}
        value={multiple ? selected : (selected[0] ?? null)}
        isMulti={Boolean(multiple)}
        isDisabled={disabled}
        required={required}
        isClearable={Boolean(empty) || Boolean(multiple)}
        isOptionDisabled={(o) => Boolean(o.disabled)}
        placeholder={placeholder ?? empty?.label ?? "Pilih..."}
        noOptionsMessage={() => "Tidak ada hasil"}
        components={{ IndicatorSeparator: null }}
        menuPortalTarget={portal}
        menuPlacement="auto"
        menuShouldScrollIntoView={false}
        openMenuOnFocus
        backspaceRemovesValue
        onChange={(picked: MultiValue<Option> | SingleValue<Option>) => commit(Array.isArray(picked) ? (picked as Option[]).map((o) => o.value) : picked ? [(picked as Option).value] : [])}
      />
    </div>
  );
}

function toList(v: string | number | null | undefined | readonly string[] | string[]): string[] {
  if (v === null || v === undefined) return [];
  if (Array.isArray(v)) return v.map(String);
  return [String(v)];
}
