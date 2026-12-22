"use client";

import { useMemo, useState } from "react";
import clsx from "clsx";
import { BuildingOffice2Icon, ClipboardDocumentListIcon, DocumentTextIcon, InboxStackIcon, InformationCircleIcon, Squares2X2Icon } from "@heroicons/react/24/outline";
import type { CountNewForm } from "@/lib/types";
import { AppLink } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { LocalSelect } from "@/components/ui/local-select";
import { ResourceForm, Input, Select, Textarea } from "@/components/forms/resource-form";
import { RowError } from "../doc-shared";

const SCOPES = {
  all: { icon: BuildingOffice2Icon, title: "Seluruh gudang", text: "Semua bin dan stok tanpa bin." },
  zone: { icon: Squares2X2Icon, title: "Satu zona", text: "Hanya bin di zona yang dipilih." },
  unbinned: { icon: InboxStackIcon, title: "Stok tanpa bin", text: "Hitung stok yang belum punya bin, sekalian taruh ke bin." },
} as const;

/** Form lembar opname baru (padanan counts/create.blade.php). */
export function CountNewForm({ data }: { data: CountNewForm }) {
  const { record: r, options } = data;
  const [warehouse, setWarehouse] = useState(r.warehouse_id ? String(r.warehouse_id) : "");
  const [scope, setScope] = useState("all");
  const [zone, setZone] = useState("");
  const zones = useMemo(() => options.zones.filter((z) => String(z.warehouse_id) === warehouse).map((z) => ({ value: String(z.id), text: z.text })), [options.zones, warehouse]);

  return (
    <ResourceForm
      action="/api/inventory/counts"
      method="POST"
      back={data.urls.back}
      submitLabel="Buat Lembar Hitung"
      title="Buat lembar hitung"
      width="max-w-none"
      footer={({ busy }) => (
        <div className="flex w-full items-center justify-between gap-3">
          <p className="hidden items-center gap-1.5 text-xs text-slate-500 sm:flex">
            <InformationCircleIcon className="size-4" /> Stok belum berubah sampai opname diposting.
          </p>
          <div className="flex gap-2">
            <AppLink href={data.urls.back} className="btn-secondary">
              Batal
            </AppLink>
            <button type="submit" className="btn-primary" disabled={busy}>
              <ClipboardDocumentListIcon className="size-5" /> {busy ? "Membuat..." : "Buat Lembar Hitung"}
            </button>
          </div>
        </div>
      )}
    >
      {({ errors }) => (
        <div className="card">
          <div className="border-b border-slate-100 px-5 py-3">
            <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
              <DocumentTextIcon className="size-5 text-slate-400" /> Informasi Opname
            </h2>
            <p className="mt-0.5 text-sm text-slate-500">Nomor dibuat otomatis, cth. {options.example_number}.</p>
          </div>
          <div className="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-3">
            <Select
              name="warehouse_id"
              label="Gudang"
              tip="Gudang yang dihitung. Lembar hitung diisi dari saldo stok gudang ini saat dokumen dibuat."
              required
              selectProps={{
                value: warehouse,
                onChange: (e) => {
                  setWarehouse(e.target.value);
                  setZone("");
                },
              }}
            >
              <option value="">Pilih gudang</option>
              {options.warehouses.map((w) => (
                <option key={w.id} value={w.id}>
                  {w.label}
                </option>
              ))}
            </Select>
            <Input
              name="count_date"
              type="date"
              label="Tanggal Opname"
              tip="Tanggal pelaksanaan hitung fisik. Penyesuaian stok dicatat dengan tanggal ini."
              defaultValue={r.count_date}
              required
              inputProps={{ max: options.today }}
            />
            <div />

            <div className="sm:col-span-3">
              <p className="form-label">
                Cakupan <span className="text-rose-500">*</span> <Hint text="Bagian gudang yang dihitung. Opname per zona lebih cepat dan gudang lain tetap bisa beroperasi." />
              </p>
              <div className="grid gap-2 sm:grid-cols-3">
                {options.scopes.map((s) => {
                  const meta = SCOPES[s.value as keyof typeof SCOPES];
                  const Icon = meta?.icon ?? BuildingOffice2Icon;
                  return (
                    <label
                      key={s.value}
                      className={clsx("flex cursor-pointer gap-3 rounded-lg border p-3 transition", scope === s.value ? "border-slate-500 bg-slate-50" : "border-slate-200 hover:bg-slate-50")}
                      data-testid={`scope-${s.value}`}
                    >
                      <input type="radio" name="scope" value={s.value} checked={scope === s.value} onChange={() => setScope(s.value)} className="mt-0.5 size-4 border-slate-300 text-brand-600" />
                      <span>
                        <span className="flex items-center gap-1.5 text-sm font-medium text-slate-900">
                          <Icon className="size-4 text-slate-400" /> {meta?.title ?? s.label}
                        </span>
                        <span className="mt-0.5 block text-xs text-slate-500">{meta?.text ?? s.label}</span>
                      </span>
                    </label>
                  );
                })}
              </div>
              <RowError message={errors.scope?.[0]} />
            </div>

            {scope === "zone" && (
              <div>
                <label className="form-label">
                  Zona <span className="text-rose-500">*</span>
                </label>
                <LocalSelect
                  name="warehouse_zone_id"
                  value={zone}
                  options={zones}
                  onChange={setZone}
                  placeholder={warehouse ? "Pilih zona" : "Pilih gudang dulu"}
                  invalid={!!errors.warehouse_zone_id}
                  aria-label="Zona"
                />
                <RowError message={errors.warehouse_zone_id?.[0]} />
              </div>
            )}

            <Textarea name="notes" label="Catatan" rows={2} className="sm:col-span-3" />
          </div>
        </div>
      )}
    </ResourceForm>
  );
}
