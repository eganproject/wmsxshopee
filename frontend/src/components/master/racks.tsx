"use client";

import { useState } from "react";
import { AppLink } from "@/components/ui/app-link";
import { ArrowUpTrayIcon, EyeIcon, PlusCircleIcon, PlusIcon, QrCodeIcon, SparklesIcon, ViewColumnsIcon } from "@heroicons/react/24/outline";
import type { RackForm, RackList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { StatusBadge, STATUS_HINT } from "./master-page";
import { DeleteButton, EditLink, LabelLink, ListFilters, ListFooter, WarehouseSelect } from "./list-tools";
import { ActiveToggle, FormSection, Input, ResourceForm, Select, Textarea } from "@/components/forms/resource-form";
import { SelectInput } from "@/components/ui/select-input";

const PATH = "/master/gudang/rak";
const th = "h-8 px-4 py-0 font-normal";

export function RacksView({ data }: { data: RackList }) {
  const { query, can } = data;

  return (
    <div className="card">
      <ListFilters path={PATH} search={query.search ?? ""} placeholder="Cari kode atau nama rak..." filtered={data.filtered}>
        <WarehouseSelect value={query.warehouse ?? ""} options={data.options.warehouses} />
        <SelectInput name="zone" defaultValue={query.zone ?? ""} className="form-input md:w-56" aria-label="Zona">
          <option value="">Semua zona</option>
          {data.options.zones.map((z) => (
            <option key={z.id} value={z.id}>
              {z.label}
            </option>
          ))}
        </SelectInput>
      </ListFilters>
      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
            <tr>
              <th className={th}>Rak</th>
              <th className={th}>Gudang / Zona</th>
              <th className={`${th} text-center`}>
                <span className="whitespace-nowrap">
                  Level <Hint text="Jumlah tingkat rak dari bawah ke atas." />
                </span>
              </th>
              <th className={`${th} text-center`}>
                Lokasi{" "}
                <span className="whitespace-nowrap">
                  Bin <Hint text="Jumlah lokasi bin (tempat simpan) yang sudah dibuat di rak ini." />
                </span>
              </th>
              <th className={`${th} text-center`}>
                <span className="whitespace-nowrap">
                  Jalur <Hint text="Nomor urut rak di jalur jalan picker di dalam zonanya. Picking list diurutkan zona → rak → level → posisi memakai nomor ini; kosong = urut kode." />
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
            {data.rows.map((r) => (
              <tr key={r.id} className="hover:bg-slate-50/60" data-testid="row">
                <td className="px-4 py-2.5">
                  <a href={r.show_url} className="font-mono font-medium text-slate-900 hover:underline">
                    {r.code}
                  </a>
                  {r.name && <p className="text-xs text-slate-500">{r.name}</p>}
                </td>
                <td className="px-4 py-2.5 text-slate-600">
                  {r.warehouse}
                  <p className="text-xs text-slate-500">{r.zone}</p>
                </td>
                <td className="px-4 py-2.5 text-center text-slate-700">{r.levels}</td>
                <td className="px-4 py-2.5 text-center">
                  <AppLink href={r.locations_url} className="font-medium text-slate-900 underline decoration-slate-300 underline-offset-2 hover:decoration-slate-900">
                    {r.locations_count}
                  </AppLink>
                </td>
                <td className="px-4 py-2.5 text-center tabular-nums text-slate-700">{r.sort_order ?? "—"}</td>
                <td className="px-4 py-2.5">
                  <StatusBadge active={r.is_active} />
                </td>
                <td className="px-4 py-2.5">
                  <div className="flex items-center justify-end gap-1">
                    <a href={r.show_url} className="btn-icon" title="Lihat isi rak">
                      <EyeIcon className="size-5" />
                    </a>
                    <LabelLink href={r.label_url} title="Cetak label A6" />
                    {can.create && (
                      <AppLink href={r.add_location_url} className="btn-icon" title="Tambah lokasi di rak ini">
                        <PlusCircleIcon className="size-5" />
                      </AppLink>
                    )}
                    {can.edit && <EditLink href={r.edit_url} />}
                    {can.delete && <DeleteButton url={`/api/master/racks/${r.id}`} title="Hapus rak?" message={`Rak ${r.code} akan dihapus permanen.`} />}
                  </div>
                </td>
              </tr>
            ))}
            {data.rows.length === 0 && <EmptyState colSpan={7} icon={ViewColumnsIcon} title="Belum ada rak" description="Tambahkan rak dan buat lokasi bin-nya sekaligus." />}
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

export function RackButtons({ data }: { data: RackList }) {
  return (
    <>
      <a href={data.urls.labels_all} className="btn-secondary" title="Cetak label A6 berlogo dengan QR untuk semua rak hasil filter">
        <QrCodeIcon className="size-5" /> Cetak Label A6 ({num(data.pagination.total)})
      </a>
      {data.can.create && (
        <>
          <a href={data.urls.import} className="btn-secondary">
            <ArrowUpTrayIcon className="size-5" /> Impor Excel / CSV
          </a>
          <AppLink href={data.urls.create} className="btn-primary">
            <PlusIcon className="size-5" /> Tambah Rak
          </AppLink>
        </>
      )}
    </>
  );
}

export function RackFormView({ data }: { data: RackForm }) {
  const { record: r } = data;
  const edit = r.id !== null;
  const [generate, setGenerate] = useState(!edit);
  const [levels, setLevels] = useState(r.levels || 4);
  const [positions, setPositions] = useState(5);
  const [code, setCode] = useState(r.code ?? "");
  const groups = [...new Set(data.options.zones.map((z) => z.group))];
  const prefix = (code || "RAK").toUpperCase();
  const pad = (n: number) => String(n || 1).padStart(2, "0");

  return (
    <ResourceForm
      action={edit ? `/api/master/racks/${r.id}` : "/api/master/racks"}
      method={edit ? "PUT" : "POST"}
      back={data.urls.back}
      submitLabel="Simpan Rak"
      title={edit ? "Simpan perubahan rak" : "Simpan rak baru"}
    >
      <div className="space-y-6">
        <FormSection title="Informasi Rak">
          <Select
            name="warehouse_zone_id"
            label="Zona"
            tip="Zona (area) tempat rak ini berada. Gudang rak mengikuti zona yang dipilih."
            defaultValue={r.warehouse_zone_id ?? ""}
            className="sm:col-span-2"
            required
          >
            <option value="">Pilih zona</option>
            {groups.map((group) => (
              <optgroup key={group} label={group}>
                {data.options.zones
                  .filter((z) => z.group === group)
                  .map((z) => (
                    <option key={z.id} value={z.id}>
                      {z.label}
                    </option>
                  ))}
              </optgroup>
            ))}
          </Select>
          <Input
            name="code"
            label="Kode Rak"
            tip="Awalan kode lokasi bin. Contoh rak A01 menghasilkan bin A01-01-01, A01-01-02, dan seterusnya."
            defaultValue={r.code}
            placeholder="cth. A01"
            hint="Unik per gudang. Dipakai sebagai awalan kode lokasi bin."
            uppercase
            required
            inputProps={{ onChange: (e) => setCode(e.target.value) }}
          />
          <Input name="name" label="Nama Rak" defaultValue={r.name} placeholder="opsional" />
          <Input
            name="levels"
            type="number"
            label="Jumlah Level (tingkat)"
            tip="Jumlah tingkat rak dari bawah ke atas. Level menjadi angka kedua di kode lokasi bin."
            defaultValue={r.levels}
            required
            inputProps={{ min: 1, max: 50, onChange: (e) => setLevels(Number(e.target.value)) }}
          />
          <Input
            name="sort_order"
            type="number"
            label="Urutan Jalur"
            tip="Nomor urut rak di jalur jalan picker di dalam zonanya (1 = rak yang dilewati pertama). Picking list diurutkan zona → rak → level → posisi memakai nomor ini. Kosong = urut menurut kode rak."
            defaultValue={r.sort_order}
            placeholder="opsional"
            hint="Kosongkan bila urutan kode rak sudah sesuai jalur jalan."
            inputProps={{ min: 0, max: 9999 }}
          />
          <Textarea name="description" label="Keterangan" defaultValue={r.description} className="sm:col-span-2" />
        </FormSection>

        <div className="card">
          <label className="flex cursor-pointer items-start gap-3 px-5 py-3">
            <input type="hidden" name="generate_locations" value="0" />
            <input type="checkbox" name="generate_locations" value="1" className="form-checkbox mt-1" checked={generate} onChange={(e) => setGenerate(e.target.checked)} />
            <span>
              <span className="flex items-center gap-2 font-semibold text-slate-900">
                <SparklesIcon className="size-5 text-slate-400" /> Buat lokasi bin otomatis
              </span>
              <span className="mt-0.5 block text-sm text-slate-500">
                {edit ? `Rak ini sudah memiliki ${r.locations_count} lokasi. Hanya lokasi yang belum ada yang akan dibuat.` : "Buat lokasi untuk setiap level dan posisi di rak ini sekaligus."}
              </span>
            </span>
          </label>
          {generate && (
            <div className="grid gap-x-6 gap-y-4 border-t border-slate-100 p-5 sm:grid-cols-2" data-testid="generate-bins">
              <Input
                name="positions"
                type="number"
                label="Jumlah Bin per Level"
                tip="Jumlah bin di setiap level, dihitung dari kiri. Posisi menjadi angka ketiga di kode lokasi bin."
                defaultValue={positions}
                inputProps={{ min: 1, max: 100, onChange: (e) => setPositions(Number(e.target.value)) }}
              />
              <div className="rounded-lg bg-slate-50 p-4 text-sm text-slate-600">
                <p>
                  Total: <span className="font-semibold text-slate-900">{(levels || 0) * (positions || 0)}</span> lokasi
                </p>
                <p className="mt-1">
                  Contoh kode: <span className="font-mono font-medium text-slate-900">{prefix}-01-01</span> s/d{" "}
                  <span className="font-mono font-medium text-slate-900">
                    {prefix}-{pad(levels)}-{pad(positions)}
                  </span>
                </p>
                <p className="mt-1 text-xs text-slate-500">Format: KODE RAK-LEVEL-POSISI</p>
              </div>
            </div>
          )}
        </div>

        <ActiveToggle checked={r.is_active} title="Status Rak" description="Rak nonaktif tidak bisa dipakai untuk penempatan barang baru." />
      </div>
    </ResourceForm>
  );
}
