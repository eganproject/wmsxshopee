"use client";

import { AppLink } from "@/components/ui/app-link";
import { ArrowDownTrayIcon, ArrowUpTrayIcon, MapPinIcon, PlusIcon, QrCodeIcon, ScissorsIcon } from "@heroicons/react/24/outline";
import type { LocationForm, LocationList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { useMe } from "@/lib/me-context";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { StatusBadge, STATUS_HINT } from "./master-page";
import { DeleteButton, EditLink, LabelLink, ListFilters, ListFooter, SelectAllHeader, SelectCell, SelectionBar, StatusSelect, useSelection, WarehouseSelect } from "./list-tools";
import { ActiveToggle, FormSection, Input, ResourceForm, Select } from "@/components/forms/resource-form";
import { SelectInput } from "@/components/ui/select-input";

const PATH = "/master/gudang/lokasi";
const th = "h-8 px-4 py-0 font-normal";

export function LocationsView({ data }: { data: LocationList }) {
  const { query, can } = data;
  const csrfToken = useMe().csrf_token;
  const sel = useSelection(data.rows.map((l) => l.id));

  return (
    <div className="card">
      <ListFilters path={PATH} search={query.search ?? ""} placeholder="Cari kode lokasi..." filtered={data.filtered}>
        <WarehouseSelect value={query.warehouse ?? ""} options={data.options.warehouses} className="md:w-52" />
        <SelectInput name="rack" defaultValue={query.rack ?? ""} className="form-input md:w-52" aria-label="Rak">
          <option value="">Semua rak</option>
          {data.options.racks.map((r) => (
            <option key={r.id} value={r.id}>
              {r.label}
            </option>
          ))}
        </SelectInput>
        <StatusSelect value={query.status ?? ""} options={data.options.statuses} className="md:w-36" />
      </ListFilters>
      <SelectionBar selected={sel.selected} labelsUrl={data.urls.labels} param="locations" onClear={sel.clear}>
        {/* Langsung ke lembar A6 (QR + kode lokasi) tanpa mampir ke halaman pengaturan: POST ke route web, pakai token CSRF sesi. */}
        <form method="POST" action={data.urls.quick_print} target="_blank">
          <input type="hidden" name="_token" value={csrfToken} />
          {Object.entries(data.quick_print.fields).map(([name, value]) => (
            <input key={name} type="hidden" name={name} value={value} />
          ))}
          {sel.selected.map((id) => (
            <input key={id} type="hidden" name={`qty[l-${id}]`} value="1" />
          ))}
          <button type="submit" className="btn-secondary" title={`Cetak QR + kode lokasi di kertas resi A6, ${data.quick_print.per_sheet} label per lembar, tinggal digunting`}>
            <ScissorsIcon className="size-5" /> Cetak Langsung A6 (QR)
          </button>
        </form>
      </SelectionBar>
      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
            <tr>
              <SelectAllHeader checked={sel.allSelected} onChange={sel.toggleAll} />
              <th className={th}>
                Kode{" "}
                <span className="whitespace-nowrap">
                  Lokasi <Hint text="Alamat bin dengan format RAK-LEVEL-POSISI. Kode ini dicetak sebagai label barcode dan di-scan saat menaruh / mengambil barang." />
                </span>
              </th>
              <th className={th}>Gudang / Zona / Rak</th>
              <th className={`${th} text-center`}>
                <span className="whitespace-nowrap">
                  Level <Hint text="Tingkat rak, dihitung dari bawah." />
                </span>
              </th>
              <th className={`${th} text-center`}>
                <span className="whitespace-nowrap">
                  Posisi <Hint text="Urutan bin di level tersebut, dihitung dari kiri." />
                </span>
              </th>
              <th className={th}>Jenis</th>
              <th className={th}>
                <span className="whitespace-nowrap">
                  Kapasitas <Hint text="Batas jumlah pcs dan berat maksimal bin, bila diisi." />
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
            {data.rows.map((l) => (
              <tr key={l.id} className="hover:bg-slate-50/60" data-testid="row">
                <SelectCell checked={sel.isSelected(l.id)} onChange={() => sel.toggle(l.id)} />
                <td className="px-4 py-2.5 font-mono font-medium text-slate-900">{l.code}</td>
                <td className="px-4 py-2.5 text-slate-600">{l.path}</td>
                <td className="px-4 py-2.5 text-center text-slate-700">{l.level ?? "—"}</td>
                <td className="px-4 py-2.5 text-center text-slate-700">{l.position ?? "—"}</td>
                <td className="px-4 py-2.5 text-slate-600">{l.type}</td>
                <td className="px-4 py-2.5 text-slate-600">{l.capacity ?? <span className="text-slate-400">—</span>}</td>
                <td className="px-4 py-2.5">
                  <StatusBadge active={l.is_active} />
                </td>
                <td className="px-4 py-2.5">
                  <div className="flex items-center justify-end gap-1">
                    <LabelLink href={l.label_url} />
                    {can.edit && <EditLink href={l.edit_url} />}
                    {can.delete && <DeleteButton url={`/api/master/locations/${l.id}`} title="Hapus lokasi?" message={`Lokasi ${l.code} akan dihapus permanen.`} />}
                  </div>
                </td>
              </tr>
            ))}
            {data.rows.length === 0 && <EmptyState colSpan={9} icon={MapPinIcon} title="Belum ada lokasi bin" description="Buat lokasi otomatis dari halaman rak, atau tambahkan satu per satu." />}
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

export function LocationButtons({ data }: { data: LocationList }) {
  return (
    <>
      <a href={data.urls.export} className="btn-secondary">
        <ArrowDownTrayIcon className="size-5" /> Ekspor Excel
      </a>
      {data.urls.labels_all && (
        <a href={data.urls.labels_all} className="btn-secondary" title="Cetak label semua lokasi sesuai filter">
          <QrCodeIcon className="size-5" /> Cetak Label ({num(data.pagination.total)})
        </a>
      )}
      {data.can.create && (
        <>
          <a href={data.urls.import} className="btn-secondary">
            <ArrowUpTrayIcon className="size-5" /> Impor Excel / CSV
          </a>
          <AppLink href={data.urls.create} className="btn-primary">
            <PlusIcon className="size-5" /> Tambah Lokasi
          </AppLink>
        </>
      )}
    </>
  );
}

export function LocationFormView({ data }: { data: LocationForm }) {
  const { record: l } = data;
  const edit = l.id !== null;
  const groups = [...new Set(data.options.racks.map((r) => r.group))];

  return (
    <ResourceForm
      action={edit ? `/api/master/locations/${l.id}` : "/api/master/locations"}
      method={edit ? "PUT" : "POST"}
      back={data.urls.back}
      submitLabel="Simpan Lokasi"
      title={edit ? "Simpan perubahan lokasi" : "Simpan lokasi baru"}
    >
      <div className="space-y-6">
        <FormSection title="Informasi Lokasi" description="Lokasi bin adalah titik terkecil penyimpanan barang yang di-scan saat put-away dan picking.">
          <Select
            name="warehouse_rack_id"
            label="Rak"
            tip="Rak tempat lokasi bin ini berada. Gudang dan zona mengikuti rak."
            defaultValue={l.warehouse_rack_id ?? ""}
            className="sm:col-span-2"
            required
          >
            <option value="">Pilih rak</option>
            {groups.map((group) => (
              <optgroup key={group} label={group}>
                {data.options.racks
                  .filter((r) => r.group === group)
                  .map((r) => (
                    <option key={r.id} value={r.id}>
                      {r.label}
                    </option>
                  ))}
              </optgroup>
            ))}
          </Select>
          <Input
            name="code"
            label="Kode Lokasi"
            tip="Alamat bin dengan format RAK-LEVEL-POSISI, misalnya A01-02-03. Kode ini di-scan saat menaruh dan mengambil barang."
            defaultValue={l.code}
            placeholder="cth. A01-02-03"
            hint="Unik per gudang. Kode ini yang dicetak sebagai label barcode."
            className="sm:col-span-2"
            uppercase
            required
          />
          <Input name="level" type="number" label="Level" tip="Tingkat rak, dihitung dari bawah (1 = paling bawah)." defaultValue={l.level} inputProps={{ min: 1 }} />
          <Input name="position" type="number" label="Posisi" tip="Urutan bin di level tersebut, dihitung dari kiri." defaultValue={l.position} inputProps={{ min: 1 }} />
          <Select name="type" label="Jenis Lokasi" tip="Bentuk tempat simpan: Bin (kotak kecil), Shelf (papan rak), Pallet, atau Lantai. Hanya sebagai informasi." defaultValue={l.type} required>
            {data.options.types.map((t) => (
              <option key={t.value} value={t.value}>
                {t.label}
              </option>
            ))}
          </Select>
          <div />
          <Input
            name="max_qty"
            type="number"
            label="Kapasitas Maks. (pcs)"
            tip="Perkiraan jumlah pcs maksimal yang muat. Kosongkan bila tidak dibatasi."
            defaultValue={l.max_qty}
            placeholder="opsional"
            inputProps={{ min: 0 }}
          />
          <Input
            name="max_weight_kg"
            type="number"
            label="Berat Maks. (kg)"
            tip="Beban maksimal bin dalam kg. Kosongkan bila tidak dibatasi."
            defaultValue={l.max_weight_kg}
            placeholder="opsional"
            inputProps={{ min: 0, step: 0.01 }}
          />
        </FormSection>
        <ActiveToggle checked={l.is_active} title="Status Lokasi" description="Lokasi nonaktif tidak bisa dipakai untuk penempatan barang baru." />
      </div>
    </ResourceForm>
  );
}
