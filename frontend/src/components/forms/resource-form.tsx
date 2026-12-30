"use client";

import { createContext, useContext, useState, type ReactNode } from "react";
import { useRouter } from "@/lib/use-router";
import { AppLink } from "@/components/ui/app-link";
import clsx from "clsx";
import { ArrowLeftIcon, CheckIcon, ExclamationTriangleIcon } from "@heroicons/react/24/outline";
import type { MasterResult } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { useToast } from "@/components/ui/toast";
import { Hint } from "@/components/ui/hint";
import { SelectInput, type SelectInputProps } from "@/components/ui/select-input";
import { DateInput, type DateKind } from "@/components/ui/date-input";

type Errors = Record<string, string[]>;

const FormContext = createContext<{ errors: Errors; busy: boolean }>({ errors: {}, busy: false });

/** Pesan error validasi untuk satu kolom (nama sama dengan name input, mis. services.0.code). */
export function useFieldError(name: string): string | null {
  const { errors } = useContext(FormContext);

  return errors[name]?.[0] ?? null;
}

export function useFormErrors(): Errors {
  return useContext(FormContext).errors;
}

type FormProps = {
  action: string;
  method?: "POST" | "PUT";
  back: string;
  submitLabel: string;
  title: string;
  /** Isi form; bentuk fungsi menerima error 422 & status sibuk untuk baris tabel yang dirender komponen induk. */
  children: ReactNode | ((ctx: { errors: Errors; busy: boolean }) => ReactNode);
  /** Dipanggil setelah sukses bila respons tidak membawa redirect. */
  onSaved?: (result: MasterResult) => void;
  /** Lebar maksimal konten form. */
  width?: string;
  /** Tombol kaki form pengganti (Batal + Simpan bawaan), misalnya Simpan Draft / Simpan & Terima. */
  footer?: (ctx: { busy: boolean }) => ReactNode;
};

/**
 * Form Master Data: data dikirim sebagai FormData (nama bracket sama dengan Blade, termasuk file),
 * error 422 ditampilkan per kolom, sukses → toast lalu pindah ke redirect dari server.
 */
export function ResourceForm({ action, method = "POST", back, submitLabel, title, children, onSaved, width = "max-w-3xl", footer }: FormProps) {
  const router = useRouter();
  const toast = useToast();
  const [errors, setErrors] = useState<Errors>({});
  const [busy, setBusy] = useState(false);

  const submit = async (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    // Tombol submit yang ditekan ikut terkirim (name/value), seperti form HTML biasa.
    const body = new FormData(e.currentTarget, (e.nativeEvent as SubmitEvent).submitter ?? undefined);
    if (method === "PUT") body.set("_method", "PUT");
    setBusy(true);
    setErrors({});
    try {
      const result = await clientApi<MasterResult>(action, { method: "POST", body });
      toast.push(result.type, result.message);
      if (result.type === "error") return;
      if (result.redirect) {
        if (result.redirect.startsWith("/app/")) router.push(result.redirect.slice(4));
        else window.location.assign(result.redirect);
      } else onSaved?.(result);
    } catch (err) {
      if (err instanceof ClientApiError && err.status === 422) {
        setErrors(err.errors);
        document.querySelector("[data-form-errors]")?.scrollIntoView({ block: "nearest", behavior: "smooth" });
      } else {
        toast.push("error", err instanceof Error ? err.message : "Gagal menyimpan.");
      }
    } finally {
      setBusy(false);
    }
  };

  const messages = [...new Set(Object.values(errors).flat())];

  return (
    <FormContext.Provider value={{ errors, busy }}>
      <form onSubmit={submit} className={clsx("mx-auto", width)} noValidate data-testid="resource-form">
        {messages.length > 0 && (
          <div role="alert" data-form-errors className="mb-6 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
            <p className="flex items-center gap-1.5 font-medium">
              <ExclamationTriangleIcon className="size-4" /> Periksa lagi isian berikut:
            </p>
            <ul className="mt-1 list-inside list-disc space-y-0.5">
              {messages.map((m) => (
                <li key={m}>{m}</li>
              ))}
            </ul>
          </div>
        )}
        {typeof children === "function" ? children({ errors, busy }) : children}
        <div className="sticky bottom-0 mt-6 flex justify-end gap-3 border-t border-slate-200 bg-slate-50/90 py-4 backdrop-blur">
          {footer ? (
            footer({ busy })
          ) : (
            <>
              <AppLink href={back} className="btn-secondary">
                Batal
              </AppLink>
              <button type="submit" className="btn-primary" disabled={busy} aria-label={title}>
                <CheckIcon className="size-5" /> {busy ? "Menyimpan..." : submitLabel}
              </button>
            </>
          )}
        </div>
      </form>
    </FormContext.Provider>
  );
}

export function BackLink({ href }: { href: string }) {
  return (
    <AppLink href={href} className="btn-secondary">
      <ArrowLeftIcon className="size-5" /> Kembali
    </AppLink>
  );
}

/** Kartu bagian form dengan judul dan keterangan. */
export function FormSection({ title, description, children, className, cols = 2 }: { title: string; description?: ReactNode; children: ReactNode; className?: string; cols?: 1 | 2 | 3 }) {
  return (
    <div className={clsx("card", className)}>
      <div className="border-b border-slate-100 px-5 py-3">
        <h2 className="text-base font-semibold text-slate-900">{title}</h2>
        {description && <p className="mt-0.5 text-sm text-slate-500">{description}</p>}
      </div>
      <div className={clsx("grid gap-x-6 gap-y-4 p-5", cols === 2 && "sm:grid-cols-2", cols === 3 && "sm:grid-cols-3")}>{children}</div>
    </div>
  );
}

type FieldProps = {
  name: string;
  label: string;
  tip?: string;
  hint?: string;
  required?: boolean;
  className?: string;
  children: (props: { id: string; invalid: boolean }) => ReactNode;
};

/** Label + tip + kontrol + error / hint (padanan x-input). */
export function Field({ name, label, tip, hint, required, className, children }: FieldProps) {
  const error = useFieldError(name);
  const id = `f-${name.replace(/[^a-zA-Z0-9_-]/g, "-")}`;

  return (
    <div className={className}>
      <label htmlFor={id} className="form-label">
        {label} {required && <span className="text-rose-500">*</span>} {tip && <Hint text={tip} />}
      </label>
      {children({ id, invalid: error !== null })}
      {error ? (
        <p className="mt-1 flex items-center gap-1 text-xs text-rose-600" data-testid={`error-${name}`}>
          <ExclamationTriangleIcon className="size-4 shrink-0" /> {error}
        </p>
      ) : (
        hint && <p className="mt-1 text-xs text-slate-400">{hint}</p>
      )}
    </div>
  );
}

type InputProps = Omit<FieldProps, "children"> & {
  type?: string;
  defaultValue?: string | number | null;
  placeholder?: string;
  uppercase?: boolean;
  inputProps?: React.InputHTMLAttributes<HTMLInputElement>;
};

const DATE_KINDS: DateKind[] = ["date", "datetime-local", "time", "month"];

export function Input({ type = "text", defaultValue, placeholder, uppercase, inputProps, ...field }: InputProps) {
  return (
    <Field {...field}>
      {({ id, invalid }) =>
        DATE_KINDS.includes(type as DateKind) ? (
          <DateInput
            id={id}
            name={field.name}
            type={type as DateKind}
            {...(inputProps && "value" in inputProps ? {} : { defaultValue: defaultValue === null || defaultValue === undefined ? "" : String(defaultValue) })}
            placeholder={placeholder}
            required={field.required}
            className={clsx("form-input", invalid && "form-input-error")}
            {...(inputProps as Omit<React.InputHTMLAttributes<HTMLInputElement>, "type" | "value" | "defaultValue" | "onChange">)}
          />
        ) : (
          <input
            id={id}
            name={field.name}
            type={type}
            {...(inputProps && "value" in inputProps ? {} : { defaultValue: defaultValue ?? "" })}
            placeholder={placeholder}
            required={field.required}
            className={clsx("form-input", uppercase && "uppercase", invalid && "form-input-error")}
            {...inputProps}
          />
        )
      }
    </Field>
  );
}

export function Textarea({ defaultValue, rows = 3, placeholder, ...field }: Omit<FieldProps, "children"> & { defaultValue?: string | null; rows?: number; placeholder?: string }) {
  return (
    <Field {...field}>
      {({ id, invalid }) => (
        <textarea id={id} name={field.name} rows={rows} defaultValue={defaultValue ?? ""} placeholder={placeholder} className={clsx("form-input", invalid && "form-input-error")} />
      )}
    </Field>
  );
}

export function Select({
  defaultValue,
  children,
  selectProps,
  ...field
}: Omit<FieldProps, "children"> & { defaultValue?: string | number | null; children: ReactNode; selectProps?: Omit<SelectInputProps, "children"> }) {
  return (
    <Field {...field}>
      {({ id, invalid }) => (
        <SelectInput
          id={id}
          name={field.name}
          {...(selectProps && "value" in selectProps ? {} : { defaultValue: defaultValue ?? "" })}
          required={field.required}
          className={clsx("form-input", invalid && "form-input-error")}
          {...selectProps}
        >
          {children}
        </SelectInput>
      )}
    </Field>
  );
}

/** Sakelar status aktif (padanan x-active-toggle): hidden 0 + checkbox 1, seperti Blade. */
export function ActiveToggle({ checked, title, description, name = "is_active" }: { checked: boolean; title: string; description?: string; name?: string }) {
  return (
    <div className="card flex items-center justify-between gap-4 px-5 py-4">
      <div>
        <p className="font-medium text-slate-900">{title}</p>
        {description && <p className="text-sm text-slate-500">{description}</p>}
      </div>
      <label className="relative inline-flex cursor-pointer items-center">
        <input type="hidden" name={name} value="0" />
        <input type="checkbox" name={name} value="1" className="peer sr-only" defaultChecked={checked} aria-label={title} />
        <span className="h-5 w-9 rounded-full bg-slate-300 transition peer-checked:bg-slate-900 peer-focus-visible:ring-2 peer-focus-visible:ring-slate-300 peer-focus-visible:ring-offset-2"></span>
        <span className="absolute left-0.5 size-4 rounded-full bg-white shadow-sm transition peer-checked:translate-x-4"></span>
      </label>
    </div>
  );
}

/** Pesan error untuk kumpulan kolom berawalan tertentu (mis. "services" → services.*). */
export function GroupErrors({ prefix }: { prefix: string }) {
  const errors = useFormErrors();
  const messages = [
    ...new Set(
      Object.entries(errors)
        .filter(([key]) => key === prefix || key.startsWith(prefix + "."))
        .flatMap(([, m]) => m),
    ),
  ];
  if (messages.length === 0) return null;

  return (
    <div className="space-y-1">
      {messages.map((m) => (
        <p key={m} className="flex items-center gap-1 text-sm text-rose-600">
          <ExclamationTriangleIcon className="size-4" /> {m}
        </p>
      ))}
    </div>
  );
}
