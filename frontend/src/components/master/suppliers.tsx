"use client";

import { AppLink } from "@/components/ui/app-link";
import { ArrowDownTrayIcon, BuildingStorefrontIcon, PlusIcon } from "@heroicons/react/24/outline";
import type { SupplierForm, SupplierList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { StatusBadge, STATUS_HINT } from "./master-page";
import { DeleteButton, EditLink, ListFilters, ListFooter, StatusSelect } from "./list-tools";
import { ActiveToggle, FormSection, Input, ResourceForm, Textarea } from "@/components/forms/resource-form";

const PATH = "/master/supplier";
const th = "h-8 px-4 py-0 font-normal";

export function SuppliersView({ data }: { data: SupplierList }) {
  const { query, can } = data;

  return (
    <div className="card">
      <ListFilters path={PATH} search={query.search ?? ""} placeholder="Cari kode, nama, kontak atau kota..." filtered={data.filtered}>
        <StatusSelect value={query.status ?? ""} options={data.options.statuses} />
      </ListFilters>
      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
            <tr>
              <th className={th}>Supplier</th>
              <th className={th}>Kontak</th>
              <th className={th}>Kota</th>
              <th className={th}>
                <span className="whitespace-nowrap">
                  Termin <Hint text="Lama waktu pembayaran ke supplier dalam hari. 0 berarti tunai / COD." />
                </span>
              </th>
              <th className={`${th} text-right`}>
                <span className="whitespace-nowrap">
                  Penerimaan <Hint text="Jumlah dokumen Penerimaan Barang dari supplier ini." />
                </span>
              </th>
              <th className={th}>
                <span className="whitespace-nowrap">
                  Status <Hint text={STATUS_HINT} />
                </span>
              </th>
              <th className={`${th} text-right`}>Aksi</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {data.rows.map((s) => (
              <tr key={s.id} className="hover:bg-slate-50/60" data-testid="row">
                <td className="px-4 py-2.5">
                  <p className="font-medium text-slate-900">{s.name}</p>
                  <p className="font-mono text-xs text-slate-500">{s.code}</p>
                </td>
                <td className="px-4 py-2.5 text-slate-600">
                  {s.contact_name ?? "—"}
                  {s.phone && <p className="text-xs text-slate-400">{s.phone}</p>}
                </td>
                <td className="px-4 py-2.5 text-slate-600">{s.city ?? "—"}</td>
                <td className="px-4 py-2.5 text-slate-600">{s.payment_term ?? "—"}</td>
                <td className="px-4 py-2.5 text-right tabular-nums text-slate-600">{num(s.receipts_count)}</td>
                <td className="px-4 py-2.5">
                  <StatusBadge active={s.is_active} />
                </td>
                <td className="px-4 py-2.5">
                  <div className="flex items-center justify-end gap-1">
                    {can.edit && <EditLink href={s.edit_url} />}
                    {can.delete && <DeleteButton url={`/api/master/suppliers/${s.id}`} title="Hapus supplier?" message={`Supplier ${s.name} akan dihapus permanen.`} />}
                  </div>
                </td>
              </tr>
            ))}
            {data.rows.length === 0 && <EmptyState colSpan={7} icon={BuildingStorefrontIcon} title="Belum ada supplier" description="Tambahkan pemasok sebelum mencatat penerimaan barang." />}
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

export function SupplierButtons({ data }: { data: SupplierList }) {
  return (
    <>
      <a href={data.urls.export} className="btn-secondary">
        <ArrowDownTrayIcon className="size-5" /> Ekspor Excel
      </a>
      {data.can.create && (
        <AppLink href={data.urls.create} className="btn-primary">
          <PlusIcon className="size-5" /> Tambah Supplier
        </AppLink>
      )}
    </>
  );
}

export function SupplierFormView({ data }: { data: SupplierForm }) {
  const { record: s } = data;
  const edit = s.id !== null;

  return (
    <ResourceForm
      action={edit ? `/api/master/suppliers/${s.id}` : "/api/master/suppliers"}
      method={edit ? "PUT" : "POST"}
      back={data.urls.back}
      submitLabel="Simpan Supplier"
      title={edit ? "Simpan perubahan supplier" : "Simpan supplier baru"}
    >
      <div className="space-y-6">
        <FormSection title="Informasi Supplier">
          <Input name="code" label="Kode Supplier" tip="Kode singkat supplier yang tampil di dokumen Penerimaan Barang." defaultValue={s.code} placeholder="cth. SUP001" uppercase required />
          <Input name="name" label="Nama Supplier" defaultValue={s.name} placeholder="cth. CV Sumber Textile" required />
          <Input name="npwp" label="NPWP" tip="Nomor Pokok Wajib Pajak supplier, bila diperlukan untuk faktur pajak." defaultValue={s.npwp} placeholder="opsional" />
          <Input
            name="payment_term_days"
            type="number"
            label="Termin Bayar (hari)"
            tip="Lama waktu pembayaran ke supplier sejak barang diterima, dalam hari. 0 berarti dibayar tunai / COD."
            defaultValue={s.payment_term_days}
            placeholder="cth. 30"
            hint="Isi 0 untuk tunai / COD."
            inputProps={{ min: 0, max: 365 }}
          />
        </FormSection>
        <FormSection title="Kontak & Alamat">
          <Input name="contact_name" label="Nama Kontak" defaultValue={s.contact_name} />
          <Input name="phone" label="No. Telepon" defaultValue={s.phone} placeholder="08xxxxxxxxxx" />
          <Input name="email" type="email" label="Email" defaultValue={s.email} />
          <Input name="city" label="Kota" defaultValue={s.city} />
          <Textarea name="address" label="Alamat" defaultValue={s.address} rows={2} className="sm:col-span-2" />
          <Textarea name="notes" label="Catatan" defaultValue={s.notes} className="sm:col-span-2" />
        </FormSection>
        <ActiveToggle checked={s.is_active} title="Status Supplier" description="Supplier nonaktif tidak muncul sebagai pilihan di penerimaan barang." />
      </div>
    </ResourceForm>
  );
}
