"use client";

import { forwardRef, useImperativeHandle, useRef, useState, type ChangeEvent, type InputHTMLAttributes } from "react";
import DatePicker, { registerLocale } from "react-datepicker";
import { id as localeId } from "date-fns/locale/id";
import { format, isValid, parse } from "date-fns";
import clsx from "clsx";
import { useMounted } from "@/lib/use-mounted";
import { CalendarIcon, ClockIcon } from "@heroicons/react/24/outline";

registerLocale("id", localeId);

export type DateKind = "date" | "datetime-local" | "time" | "month";

type Props = Omit<InputHTMLAttributes<HTMLInputElement>, "type" | "value" | "defaultValue" | "onChange"> & {
  type?: DateKind;
  value?: string | null;
  defaultValue?: string | null;
  /** Dipanggil dengan event dari <input hidden> pembawa nilai (e.target.value = format ISO). */
  onChange?: (e: ChangeEvent<HTMLInputElement>) => void;
};

/* Format nilai yang dikirim ke server (sama dengan <input type=...> bawaan) dan format tampilan. */
const KINDS: Record<DateKind, { wire: string[]; show: string[]; placeholder: string }> = {
  date: { wire: ["yyyy-MM-dd"], show: ["d MMM yyyy", "dd/MM/yyyy", "d-M-yyyy", "yyyy-MM-dd"], placeholder: "Pilih tanggal" },
  "datetime-local": {
    wire: ["yyyy-MM-dd'T'HH:mm", "yyyy-MM-dd'T'HH:mm:ss", "yyyy-MM-dd HH:mm:ss", "yyyy-MM-dd HH:mm"],
    show: ["d MMM yyyy HH:mm", "dd/MM/yyyy HH:mm"],
    placeholder: "Pilih tanggal & jam",
  },
  time: { wire: ["HH:mm", "HH:mm:ss"], show: ["HH:mm"], placeholder: "JJ:MM" },
  month: { wire: ["yyyy-MM"], show: ["MMMM yyyy", "MM/yyyy"], placeholder: "Pilih bulan" },
};

function toDate(value: string | null | undefined, kind: DateKind): Date | null {
  if (!value) return null;
  for (const f of KINDS[kind].wire) {
    const d = parse(value, f, new Date());
    if (isValid(d)) return d;
  }
  return null;
}

const toWire = (d: Date | null, kind: DateKind) => (d && isValid(d) ? format(d, KINDS[kind].wire[0]) : "");

/**
 * Pengganti <input type="date|datetime-local|time|month" class="form-input">: kalender/jam bergaya
 * sama dengan Flatpickr di Blade (bahasa Indonesia, bisa diketik, tombol kosongkan).
 *
 * Nilai disimpan di <input type="hidden" name=...> dalam format ISO yang sama dengan input bawaan,
 * jadi FormData dan `form.elements.namedItem(name)` tetap berlaku. `ref` menunjuk ke input hidden itu.
 */
export const DateInput = forwardRef<HTMLInputElement, Props>(function DateInput(
  { type = "date", value, defaultValue, onChange, className, name, id, min, max, placeholder, disabled, required, title, "aria-label": ariaLabel, ...rest },
  ref,
) {
  const hidden = useRef<HTMLInputElement>(null);
  useImperativeHandle(ref, () => hidden.current as HTMLInputElement);
  const controlled = value !== undefined;
  const [inner, setInner] = useState<string>(defaultValue ?? "");
  const current = controlled ? (value ?? "") : inner;
  const mounted = useMounted();

  const kind = KINDS[type];
  const selected = toDate(current, type);
  const invalid = /\bform-input-error\b/.test(className ?? "");
  const box = (className ?? "").replace(/\bform-input(-error)?\b/g, "").trim();

  const commit = (d: Date | null) => {
    const next = toWire(d, type);
    if (!controlled) setInner(next);
    const el = hidden.current;
    if (!el) return;
    el.value = next;
    // Input hidden tidak memicu onChange React, jadi dipanggil langsung dengan event tiruan.
    onChange?.({ target: el, currentTarget: el, type: "change" } as unknown as ChangeEvent<HTMLInputElement>);
  };

  const Icon = type === "time" ? ClockIcon : CalendarIcon;
  const inputClass = clsx("form-input cursor-pointer pr-8", invalid && "form-input-error");

  return (
    <div className={clsx("relative", box)} title={title}>
      <input ref={hidden} type="hidden" name={name} value={current} disabled={disabled} readOnly {...rest} />
      {mounted ? (
        <DatePicker
          id={id}
          selected={selected}
          onChange={(d: Date | null) => commit(d)}
          locale="id"
          dateFormat={kind.show}
          placeholderText={placeholder ?? kind.placeholder}
          className={inputClass}
          autoComplete="off"
          disabled={disabled}
          required={required}
          customInput={<input aria-label={ariaLabel} data-kind={type} />}
          isClearable={!disabled && Boolean(selected)}
          clearButtonTitle="Kosongkan"
          clearButtonClassName="dp-clear"
          showPopperArrow={false}
          portalId="dp-portal"
          popperClassName="dp-popper"
          calendarClassName={clsx("dp-calendar", type === "time" && "dp-only-time")}
          minDate={toDate(min as string | undefined, type === "time" ? "date" : type) ?? undefined}
          maxDate={toDate(max as string | undefined, type === "time" ? "date" : type) ?? undefined}
          showTimeSelect={type === "datetime-local" || type === "time"}
          showTimeSelectOnly={type === "time"}
          timeIntervals={type === "time" ? 30 : 15}
          timeFormat="HH:mm"
          timeCaption="Jam"
          showMonthYearPicker={type === "month"}
          showMonthDropdown={type === "date" || type === "datetime-local"}
          showYearDropdown={type === "date" || type === "datetime-local"}
          dropdownMode="select"
          todayButton={type === "date" ? "Hari ini" : undefined}
          preventOpenOnFocus={false}
          enableTabLoop={false}
        />
      ) : (
        <input
          id={id}
          type="text"
          readOnly
          aria-label={ariaLabel}
          className={inputClass}
          placeholder={placeholder ?? kind.placeholder}
          value={selected ? format(selected, kind.show[0], { locale: localeId }) : ""}
          disabled={disabled}
        />
      )}
      <Icon className="pointer-events-none absolute top-1/2 right-2.5 size-4 -translate-y-1/2 text-slate-400" />
    </div>
  );
});
