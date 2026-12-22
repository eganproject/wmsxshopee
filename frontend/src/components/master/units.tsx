"use client";

import { AppLink } from "@/components/ui/app-link";
import { PlusIcon, ScaleIcon } from "@heroicons/react/24/outline";
import type { UnitForm, UnitList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { StatusBadge, STATUS_HINT } from "./master-page";
import { DeleteButton, EditLink, ListFilters, ListFooter, StatusSelect } from "./list-tools";
import { ActiveToggle, FormSection, Input, ResourceForm } from "@/components/forms/resource-form";

const PATH = "/master/produk/satuan";

export function UnitsView({ data }: { data: UnitList }) {
  const { query, can } = data;

  return (
    <div className="card">
      <ListFilters path={PATH} search={query.search ?? ""} placeholder="Cari kode atau nama satuan..." filtered={data.filtered}>
        <StatusSelect value={query.status ?? ""} options={data.options.statuses} />
      </ListFilters>
      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
            <tr>
              <th className="px-5 py-3">Kode</th>
              <th className="px-5 py-3">Nama Satuan</th>
              <th className="px-5 py-3 text-center">
                <span className="whitespace-nowrap">
                  Produk <Hint text="Jumlah produk yang memakai satuan ini. Satuan yang masih dipakai tidak bisa dihapus." />
                </span>
              </th>
              <th className="px-5 py-3">
                <span className="whitespace-nowrap">
                  Status <Hint text={STATUS_HINT} />
                </span>
              </th>
              <th className="px-5 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {data.rows.map((unit) => (
              <tr key={unit.id} className="hover:bg-slate-50/60" data-testid="row">
                <td className="px-5 py-3.5 font-mono font-medium text-slate-900">{unit.code}</td>
                <td className="px-5 py-3.5 text-slate-600">{unit.name}</td>
                <td className="px-5 py-3.5 text-center text-slate-600">{unit.products_count}</td>
                <td className="px-5 py-3.5">
                  <StatusBadge active={unit.is_active} />
                </td>
                <td className="px-5 py-3.5">
                  <div className="flex items-center justify-end gap-1">
                    {can.edit && <EditLink href={unit.edit_url} />}
                    {can.delete && <DeleteButton url={`/api/master/units/${unit.id}`} title="Hapus satuan?" message={`Satuan ${unit.name} akan dihapus permanen.`} />}
                  </div>
                </td>
              </tr>
            ))}
            {data.rows.length === 0 && <EmptyState colSpan={5} icon={ScaleIcon} title="Belum ada satuan" description="Tambahkan satuan seperti PCS atau BOX." />}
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

export function UnitCreateButton({ href }: { href: string }) {
  return (
    <AppLink href={href} className="btn-primary">
      <PlusIcon className="size-5" /> Tambah Satuan
    </AppLink>
  );
}

export function UnitFormView({ data }: { data: UnitForm }) {
  const { record: u } = data;
  const edit = u.id !== null;

  return (
    <ResourceForm
      action={edit ? `/api/master/units/${u.id}` : "/api/master/units"}
      method={edit ? "PUT" : "POST"}
      back={data.urls.back}
      submitLabel="Simpan Satuan"
      title={edit ? "Simpan perubahan satuan" : "Simpan satuan baru"}
    >
      <div className="space-y-6">
        <FormSection title="Informasi Satuan">
          <Input
            name="code"
            label="Kode Satuan"
            tip="Singkatan satuan yang tampil di samping angka stok, misalnya PCS, BOX, atau KG."
            defaultValue={u.code}
            placeholder="cth. PCS"
            hint="Huruf, angka, - dan _. Otomatis huruf kapital."
            uppercase
            required
          />
          <Input name="name" label="Nama Satuan" defaultValue={u.name} placeholder="cth. Pieces" required />
        </FormSection>
        <ActiveToggle checked={u.is_active} title="Status Satuan" description="Satuan nonaktif tidak muncul sebagai pilihan di form produk." />
      </div>
    </ResourceForm>
  );
}
