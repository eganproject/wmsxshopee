"use client";

import { useState } from "react";
import clsx from "clsx";
import { CheckIcon } from "@heroicons/react/24/outline";
import type { PermissionGroup } from "@/lib/types";
import { Icon } from "@/components/icon";

/**
 * Matriks checkbox permission per modul (padanan x-permission-matrix).
 * Nilai dikirim sebagai permissions[] lewat FormData form induk; permission yang sudah
 * didapat dari role tampil terkunci (disabled → tidak terkirim, sama seperti Blade).
 */
export function PermissionMatrix({ groups, selected, inherited }: { groups: PermissionGroup[]; selected: string[]; inherited?: (name: string) => boolean }) {
  const [checked, setChecked] = useState<Set<string>>(() => new Set(selected));
  const toggle = (name: string, on: boolean) =>
    setChecked((prev) => {
      const next = new Set(prev);
      if (on) next.add(name);
      else next.delete(name);
      return next;
    });

  return (
    <div className="grid items-start gap-4 md:grid-cols-2" data-testid="permission-matrix">
      {groups.map((group) => {
        const free = group.permissions.filter((p) => !inherited?.(p.name));
        const allOn = free.length > 0 && free.every((p) => checked.has(p.name));

        return (
          <div key={group.key} className="rounded-xl border border-slate-200">
            <div className="flex items-center justify-between gap-3 border-b border-slate-100 bg-slate-50 px-4 py-2.5">
              <span className="flex items-center gap-2 text-sm font-medium text-slate-900">
                <Icon name={group.icon} className="size-4 text-slate-500" />
                {group.label}
              </span>
              <button
                type="button"
                className="text-xs text-slate-600 hover:text-slate-900"
                onClick={() =>
                  setChecked((prev) => {
                    const next = new Set(prev);
                    free.forEach((p) => (allOn ? next.delete(p.name) : next.add(p.name)));
                    return next;
                  })
                }
              >
                {allOn ? "Hapus semua" : "Pilih semua"}
              </button>
            </div>
            <div className="divide-y divide-slate-100">
              {group.permissions.map((permission) => {
                const locked = inherited?.(permission.name) ?? false;

                return (
                  <label key={permission.name} className={clsx("flex cursor-pointer items-center gap-3 px-4 py-2 hover:bg-slate-50", locked && "cursor-default opacity-70")}>
                    <input
                      type="checkbox"
                      name="permissions[]"
                      value={permission.name}
                      data-permission={permission.name}
                      className="form-checkbox"
                      checked={checked.has(permission.name)}
                      disabled={locked}
                      onChange={(e) => toggle(permission.name, e.target.checked)}
                    />
                    <span className="flex-1">
                      <span className="block text-sm text-slate-700">{permission.label}</span>
                      <code className="text-xs text-slate-400">{permission.name}</code>
                    </span>
                    {locked && (
                      <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">
                        <CheckIcon className="size-3" /> dari role
                      </span>
                    )}
                  </label>
                );
              })}
            </div>
          </div>
        );
      })}
    </div>
  );
}

/** Sakelar hidden 0 + checkbox 1 (seperti Blade) yang juga melapor ke state React. */
export function Switch({ name, checked, onChange, label }: { name: string; checked: boolean; onChange: (on: boolean) => void; label: string }) {
  return (
    <label className="flex shrink-0 cursor-pointer items-center gap-2 text-sm text-slate-700">
      <span>{label}</span>
      <span className="relative inline-flex items-center">
        <input type="hidden" name={name} value="0" />
        <input type="checkbox" name={name} value="1" className="peer sr-only" checked={checked} onChange={(e) => onChange(e.target.checked)} aria-label={label} />
        <span className="h-5 w-9 rounded-full bg-slate-300 transition peer-checked:bg-slate-900 peer-focus-visible:ring-2 peer-focus-visible:ring-slate-300 peer-focus-visible:ring-offset-2"></span>
        <span className="absolute left-0.5 size-4 rounded-full bg-white shadow-sm transition peer-checked:translate-x-4"></span>
      </span>
    </label>
  );
}

/** Kartu pilihan bercentang (role / gudang / toko) dengan ring saat terpilih. */
export function CheckCard({
  name,
  value,
  checked,
  disabled,
  onChange,
  title,
  subtitle,
  testId,
}: {
  name: string;
  value: string | number;
  checked: boolean;
  disabled?: boolean;
  onChange: (on: boolean) => void;
  title: string;
  subtitle?: string;
  testId?: string;
}) {
  return (
    <label
      className={clsx(
        "flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition hover:border-slate-300",
        checked ? "border-slate-900 ring-1 ring-slate-900" : "border-slate-200",
        disabled && "opacity-60",
      )}
      data-testid={testId}
    >
      <input type="checkbox" name={name} value={value} className="form-checkbox mt-0.5" checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} />
      <span className="min-w-0">
        <span className="block text-sm font-medium text-slate-900">{title}</span>
        {subtitle && <span className="block text-xs text-slate-500">{subtitle}</span>}
      </span>
    </label>
  );
}
