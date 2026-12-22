"use client";

import { useState } from "react";
import { AppLink } from "@/components/ui/app-link";
import clsx from "clsx";
import { ArrowDownTrayIcon, PlusIcon, TrashIcon, TruckIcon } from "@heroicons/react/24/outline";
import type { CourierForm, CourierList, CourierService } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { StatusBadge, STATUS_HINT } from "./master-page";
import { DeleteButton, EditLink, ListFilters, ListFooter, StatusSelect } from "./list-tools";
import { ActiveToggle, FormSection, GroupErrors, Input, ResourceForm, Textarea, useFieldError } from "@/components/forms/resource-form";

const PATH = "/master/kurir";
const th = "h-8 px-4 py-0 font-normal";

export function CouriersView({ data }: { data: CourierList }) {
  const { query, can } = data;

  return (
    <div className="card">
      <ListFilters path={PATH} search={query.search ?? ""} placeholder="Cari kode atau nama kurir..." filtered={data.filtered}>
        <StatusSelect value={query.status ?? ""} options={data.options.statuses} />
      </ListFilters>
      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
            <tr>
              <th className={th}>Kurir</th>
              <th className={th}>
                <span className="whitespace-nowrap">
                  Layanan <Hint text="Jenis layanan kurir yang tersedia, misalnya REG atau YES." />
                </span>
              </th>
              <th className={th}>
                Batas{" "}
                <span className="whitespace-nowrap">
                  Pickup <Hint text="Jam terakhir kurir menjemput. Pesanan setelah jam ini dikirim hari berikutnya." />
                </span>
              </th>
              <th className={th}>Kontak</th>
              <th className={th}>
                <span className="whitespace-nowrap">
                  Status <Hint text={STATUS_HINT} />
                </span>
              </th>
              <th className={`${th} text-right`}>Aksi</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {data.rows.map((c) => (
              <tr key={c.id} className="hover:bg-slate-50/60" data-testid="row">
                <td className="px-4 py-2.5">
                  <p className="font-medium text-slate-900">{c.name}</p>
                  <p className="font-mono text-xs text-slate-500">{c.code}</p>
                </td>
                <td className="px-4 py-2.5">
                  <div className="flex flex-wrap gap-1.5">
                    {c.services.length === 0 && <span className="text-xs text-slate-400">—</span>}
                    {c.services.map((s) => (
                      <span key={s.code} className="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700" title={s.name}>
                        {s.code}
                      </span>
                    ))}
                  </div>
                </td>
                <td className="px-4 py-2.5 text-slate-600">{c.pickup_cutoff ?? "—"}</td>
                <td className="px-4 py-2.5 text-slate-600">
                  {c.contact_name ?? "—"}
                  {c.contact_phone && <p className="text-xs text-slate-400">{c.contact_phone}</p>}
                </td>
                <td className="px-4 py-2.5">
                  <StatusBadge active={c.is_active} />
                </td>
                <td className="px-4 py-2.5">
                  <div className="flex items-center justify-end gap-1">
                    {can.edit && <EditLink href={c.edit_url} />}
                    {can.delete && <DeleteButton url={`/api/master/couriers/${c.id}`} title="Hapus kurir?" message={`Kurir ${c.name} akan dihapus permanen.`} />}
                  </div>
                </td>
              </tr>
            ))}
            {data.rows.length === 0 && <EmptyState colSpan={6} icon={TruckIcon} title="Belum ada kurir" description="Tambahkan ekspedisi yang dipakai untuk pengiriman." />}
          </tbody>
        </table>
      </div>
      {data.pagination.last_page > 1 && (
        <ListFooter>
          <Pagination {...data.pagination} current={data.pagination.current_page} last={data.pagination.last_page} href={(page) => `${PATH}${withQuery(query, { page: String(page) })}`} />
        </ListFooter>
      )}
    </div>
  );
}

export function CourierButtons({ data }: { data: CourierList }) {
  return (
    <>
      <a href={data.urls.export} className="btn-secondary">
        <ArrowDownTrayIcon className="size-5" /> Ekspor Excel
      </a>
      {data.can.create && (
        <AppLink href={data.urls.create} className="btn-primary">
          <PlusIcon className="size-5" /> Tambah Kurir
        </AppLink>
      )}
    </>
  );
}

export function CourierFormView({ data }: { data: CourierForm }) {
  const { record: c } = data;
  const edit = c.id !== null;

  return (
    <ResourceForm
      action={edit ? `/api/master/couriers/${c.id}` : "/api/master/couriers"}
      method={edit ? "PUT" : "POST"}
      back={data.urls.back}
      submitLabel="Simpan Kurir"
      title={edit ? "Simpan perubahan kurir" : "Simpan kurir baru"}
    >
      <div className="space-y-6">
        <FormSection title="Informasi Kurir">
          <Input
            name="code"
            label="Kode Kurir"
            tip="Kode singkat kurir, misalnya JNE atau SPX. Dipakai untuk filter dan mencocokkan kurir dari pesanan marketplace."
            defaultValue={c.code}
            placeholder="cth. JNE"
            uppercase
            required
          />
          <Input name="name" label="Nama Kurir" defaultValue={c.name} placeholder="cth. JNE Express" required />
          <Input
            name="tracking_url"
            label="URL Lacak Resi"
            tip="Alamat halaman lacak kurir. Tulis {resi} di tempat nomor resi, nanti nomor resi di pesanan bisa diklik langsung ke halaman lacak."
            defaultValue={c.tracking_url}
            placeholder="https://contoh.com/lacak?resi={resi}"
            hint="Gunakan {resi} sebagai tempat nomor resi."
            className="sm:col-span-2"
          />
          <Input
            name="pickup_cutoff"
            type="time"
            label="Batas Jam Pickup"
            tip="Jam terakhir kurir biasanya menjemput paket. Patokan untuk tim gudang: pesanan yang masuk setelah jam ini umumnya baru dikirim besok."
            defaultValue={c.pickup_cutoff}
            hint="Pesanan setelah jam ini dikirim besok."
          />
          <Input
            name="shopee_logistics_channel_id"
            label="ID Channel Logistik Shopee"
            tip="ID logistik dari Shopee (logistics_channel_id) untuk kurir ini, supaya pesanan Shopee otomatis tercatat dengan kurir yang tepat."
            defaultValue={c.shopee_logistics_channel_id}
            placeholder="opsional"
            hint="Untuk pemetaan saat integrasi API Shopee."
          />
        </FormSection>
        <ServicesSection initial={c.services} />
        <FormSection title="Kontak Pickup">
          <Input name="contact_name" label="Nama Kontak" defaultValue={c.contact_name} />
          <Input name="contact_phone" label="No. Telepon" defaultValue={c.contact_phone} placeholder="08xxxxxxxxxx" />
          <Textarea name="notes" label="Catatan" defaultValue={c.notes} className="sm:col-span-2" />
        </FormSection>
        <ActiveToggle checked={c.is_active} title="Status Kurir" description="Kurir nonaktif tidak muncul sebagai pilihan pengiriman." />
      </div>
    </ResourceForm>
  );
}

/** Baris layanan kurir (kode + nama) yang bisa ditambah / dihapus. */
function ServicesSection({ initial }: { initial: CourierService[] }) {
  const [rows, setRows] = useState<(CourierService & { key: number })[]>(() => initial.map((s, i) => ({ ...s, key: i })));
  const [nextKey, setNextKey] = useState(initial.length);

  return (
    <div className="card">
      <div className="flex items-center justify-between gap-4 border-b border-slate-100 px-5 py-3">
        <div>
          <h2 className="text-base font-semibold text-slate-900">Jenis Layanan</h2>
          <p className="mt-0.5 text-sm text-slate-500">cth. REG (Reguler), YES (Yakin Esok Sampai), CARGO.</p>
        </div>
        <button
          type="button"
          className="btn-secondary"
          onClick={() => {
            setRows((r) => [...r, { code: "", name: "", key: nextKey }]);
            setNextKey((k) => k + 1);
          }}
        >
          <PlusIcon className="size-5" /> Tambah
        </button>
      </div>
      <div className="space-y-3 p-5">
        <GroupErrors prefix="services" />
        {rows.map((row, index) => (
          <ServiceRow key={row.key} index={index} row={row} onRemove={() => setRows((r) => r.filter((x) => x.key !== row.key))} />
        ))}
        {rows.length === 0 && <p className="text-sm text-slate-500">Belum ada layanan.</p>}
      </div>
    </div>
  );
}

function ServiceRow({ index, row, onRemove }: { index: number; row: CourierService; onRemove: () => void }) {
  const codeError = useFieldError(`services.${index}.code`);
  const nameError = useFieldError(`services.${index}.name`);

  return (
    <div className="flex items-center gap-3" data-testid="service-row">
      <input
        type="text"
        className={clsx("form-input w-32 uppercase", codeError && "form-input-error")}
        placeholder="Kode"
        name={`services[${index}][code]`}
        defaultValue={row.code}
        aria-label="Kode layanan"
      />
      <input
        type="text"
        className={clsx("form-input flex-1", nameError && "form-input-error")}
        placeholder="Nama layanan"
        name={`services[${index}][name]`}
        defaultValue={row.name}
        aria-label="Nama layanan"
      />
      <button type="button" className="btn-icon hover:bg-rose-50 hover:text-rose-600" title="Hapus layanan" onClick={onRemove}>
        <TrashIcon className="size-5" />
      </button>
    </div>
  );
}
