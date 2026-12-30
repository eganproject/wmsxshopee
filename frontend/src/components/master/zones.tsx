"use client";

import { useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import { AppLink } from "@/components/ui/app-link";
import clsx from "clsx";
import { ArrowUpTrayIcon, EyeIcon, PlusCircleIcon, PlusIcon, QrCodeIcon, Squares2X2Icon, TrashIcon } from "@heroicons/react/24/outline";
import type { ZoneForm, ZoneList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { clientApi } from "@/lib/client-api";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { useToast } from "@/components/ui/toast";
import { StatusBadge, STATUS_HINT } from "./master-page";
import { DeleteButton, EditLink, LabelLink, ListFilters, ListFooter, SelectAllHeader, SelectCell, SelectionBar, useSelection, WarehouseSelect } from "./list-tools";
import { ActiveToggle, FormSection, Input, ResourceForm, Select, Textarea } from "@/components/forms/resource-form";
import { SelectInput } from "@/components/ui/select-input";

const PATH = "/master/gudang/zona";
const th = "h-8 px-4 py-0 font-normal";
const AREA_CLASS: Record<string, string> = { fast: "bg-emerald-50 text-emerald-700", slow: "bg-amber-50 text-amber-700", dead: "bg-slate-100 text-slate-600" };

export function ZonesView({ data }: { data: ZoneList }) {
  const { query, can } = data;
  const sel = useSelection(data.rows.map((z) => z.id));

  return (
    <div className="card">
      <ListFilters path={PATH} search={query.search ?? ""} placeholder="Cari kode atau nama zona..." filtered={data.filtered}>
        <WarehouseSelect value={query.warehouse ?? ""} options={data.options.warehouses} />
        <SelectInput name="type" defaultValue={query.type ?? ""} className="form-input md:w-52" aria-label="Jenis">
          <option value="">Semua jenis</option>
          {data.options.types.map((t) => (
            <option key={t.value} value={t.value}>
              {t.label}
            </option>
          ))}
        </SelectInput>
      </ListFilters>
      <SelectionBar selected={sel.selected} labelsUrl={data.urls.labels} param="zones" onClear={sel.clear}>
        {can.delete && <BulkDeleteZones ids={sel.selected} onDone={sel.clear} />}
      </SelectionBar>
      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
            <tr>
              <SelectAllHeader checked={sel.allSelected} onChange={sel.toggleAll} />
              <th className={th}>Zona</th>
              <th className={th}>Gudang</th>
              <th className={th}>
                <span className="whitespace-nowrap">
                  Jenis <Hint text="Fungsi area, misalnya Penerimaan, Penyimpanan, Picking, Packing, Pengiriman, Karantina atau Retur." />
                </span>
              </th>
              <th className={`${th} text-center`}>
                <span className="whitespace-nowrap">
                  Rak <Hint text="Jumlah rak di zona ini." />
                </span>
              </th>
              <th className={`${th} text-center`}>
                <span className="whitespace-nowrap">
                  Jalur <Hint text="Nomor urut zona di jalur jalan picker. Picking list diurutkan zona → rak → level → posisi memakai nomor ini; kosong = urut kode." />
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
            {data.rows.map((z) => (
              <tr key={z.id} className="hover:bg-slate-50/60" data-testid="row">
                <SelectCell checked={sel.isSelected(z.id)} onChange={() => sel.toggle(z.id)} />
                <td className="px-4 py-2.5">
                  <a href={z.show_url} className="font-medium text-slate-900 hover:underline">
                    {z.name}
                  </a>
                  <p className="font-mono text-xs text-slate-500">{z.code}</p>
                </td>
                <td className="cell-wrap px-4 py-2.5 text-slate-600">{z.warehouse}</td>
                <td className="px-4 py-2.5">
                  <span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">{z.type}</span>
                  {z.moving_area && <span className={clsx("ml-1 rounded-full px-2.5 py-0.5 text-xs font-medium", AREA_CLASS[z.moving_area])}>{z.moving_area_label}</span>}
                </td>
                <td className="px-4 py-2.5 text-center">
                  <AppLink href={z.racks_url} className="font-medium text-slate-900 underline decoration-slate-300 underline-offset-2 hover:decoration-slate-900">
                    {z.racks_count}
                  </AppLink>
                </td>
                <td className="px-4 py-2.5 text-center tabular-nums text-slate-700">{z.sort_order ?? "—"}</td>
                <td className="px-4 py-2.5">
                  <StatusBadge active={z.is_active} />
                </td>
                <td className="px-4 py-2.5">
                  <div className="flex items-center justify-end gap-1">
                    <a href={z.show_url} className="btn-icon" title="Lihat isi zona">
                      <EyeIcon className="size-5" />
                    </a>
                    <LabelLink href={z.label_url} title="Cetak label A6" />
                    {can.create && (
                      <AppLink href={z.add_rack_url} className="btn-icon" title="Tambah rak di zona ini">
                        <PlusCircleIcon className="size-5" />
                      </AppLink>
                    )}
                    {can.edit && <EditLink href={z.edit_url} />}
                    {can.delete && (
                      <DeleteButton
                        url={`/api/master/zones/${z.id}`}
                        title="Hapus zona?"
                        message={`Zona ${z.name} akan dihapus permanen${z.racks_count ? ` beserta ${z.racks_count} rak dan bin kosong di dalamnya.` : "."}`}
                      />
                    )}
                  </div>
                </td>
              </tr>
            ))}
            {data.rows.length === 0 && <EmptyState colSpan={8} icon={Squares2X2Icon} title="Belum ada zona" description="Tambahkan zona untuk membagi area gudang." />}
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

/** Hapus zona terpilih: zona berisi stok / lokasi tetap / dokumen dilewati dan dilaporkan. */
function BulkDeleteZones({ ids, onDone }: { ids: number[]; onDone: () => void }) {
  const router = useRouter();
  const toast = useToast();
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [, startTransition] = useTransition();

  const run = async () => {
    setBusy(true);
    try {
      const result = await clientApi<{ messages: { type: "success" | "warning" | "error" | "info"; message: string }[] }>("/api/master/zones", { method: "DELETE", json: { zones: ids } });
      result.messages.forEach((m) => toast.push(m.type, m.message));
      onDone();
      startTransition(() => router.refresh());
    } catch (err) {
      toast.push("error", err instanceof Error ? err.message : "Gagal menghapus.");
    } finally {
      setBusy(false);
      setOpen(false);
    }
  };

  return (
    <>
      <button type="button" className="btn-secondary text-rose-600 hover:bg-rose-50" onClick={() => setOpen(true)}>
        <TrashIcon className="size-5" /> Hapus Terpilih
      </button>
      <ConfirmDialog
        options={
          open
            ? {
                title: "Hapus zona terpilih?",
                message: `${ids.length} zona akan dihapus permanen beserta rak dan bin kosong di dalamnya.\nZona yang masih berisi stok, dipakai sebagai lokasi tetap SKU, atau dirujuk dokumen akan dilewati dan dilaporkan.`,
                confirmText: "Hapus",
                variant: "danger",
              }
            : null
        }
        onConfirm={run}
        onCancel={() => !busy && setOpen(false)}
        busy={busy}
      />
    </>
  );
}

export function ZoneButtons({ data }: { data: ZoneList }) {
  return (
    <>
      <a href={data.urls.labels_all} className="btn-secondary" title="Cetak label A6 berlogo dengan QR untuk semua zona hasil filter">
        <QrCodeIcon className="size-5" /> Cetak Label A6 ({num(data.pagination.total)})
      </a>
      {data.can.create && (
        <>
          <a href={data.urls.import} className="btn-secondary">
            <ArrowUpTrayIcon className="size-5" /> Impor Excel / CSV
          </a>
          <AppLink href={data.urls.create} className="btn-primary">
            <PlusIcon className="size-5" /> Tambah Zona
          </AppLink>
        </>
      )}
    </>
  );
}

export function ZoneFormView({ data }: { data: ZoneForm }) {
  const { record: z } = data;
  const edit = z.id !== null;

  return (
    <ResourceForm
      action={edit ? `/api/master/zones/${z.id}` : "/api/master/zones"}
      method={edit ? "PUT" : "POST"}
      back={data.urls.back}
      submitLabel="Simpan Zona"
      title={edit ? "Simpan perubahan zona" : "Simpan zona baru"}
    >
      <div className="space-y-6">
        <FormSection title="Informasi Zona" description="Zona membagi area gudang sesuai fungsinya, misalnya penerimaan, penyimpanan, atau packing.">
          <Select name="warehouse_id" label="Gudang" tip="Gudang tempat zona ini berada." defaultValue={z.warehouse_id ?? ""} className="sm:col-span-2" required>
            <option value="">Pilih gudang</option>
            {data.options.warehouses.map((w) => (
              <option key={w.id} value={w.id}>
                {w.code} · {w.name}
                {w.is_active === false ? " (nonaktif)" : ""}
              </option>
            ))}
          </Select>
          <Input
            name="code"
            label="Kode Zona"
            tip="Kode singkat zona, misalnya A atau INB. Dipakai untuk mengelompokkan rak."
            defaultValue={z.code}
            placeholder="cth. A"
            hint="Unik di dalam satu gudang."
            uppercase
            required
          />
          <Input name="name" label="Nama Zona" defaultValue={z.name} placeholder="cth. Zona Penyimpanan A" required />
          <Select
            name="type"
            label="Jenis Zona"
            tip="Fungsi area: Penerimaan untuk barang datang, Penyimpanan / Picking untuk stok jual, Packing dan Pengiriman untuk paket keluar, Karantina untuk barang rusak, Retur untuk barang kembali."
            defaultValue={z.type}
            className="sm:col-span-2"
            required
          >
            {data.options.types.map((t) => (
              <option key={t.value} value={t.value}>
                {t.label}
              </option>
            ))}
          </Select>
          <Input
            name="sort_order"
            type="number"
            label="Urutan Jalur"
            tip="Nomor urut zona di jalur jalan picker (1 = zona yang dilewati pertama). Picking list dan menu Ambil Barang di Android diurutkan zona → rak → level → posisi memakai nomor ini. Kosong = urut menurut kode zona."
            defaultValue={z.sort_order}
            placeholder="opsional"
            hint="Kosongkan bila urutan kode zona sudah sesuai jalur jalan."
            className="sm:col-span-2"
            inputProps={{ min: 0, max: 9999 }}
          />
          <Select
            name="moving_area"
            label="Area Pergerakan Barang"
            tip="Tandai zona ini sebagai area barang fast moving, slow moving, atau dead stock (tidak bergerak). Dipakai menu Rapikan Gudang di aplikasi Android: stok SKU yang berada di area yang tidak sesuai kelasnya jadi tugas pindah, dan bin kosong di area ini disarankan sebagai tujuan."
            defaultValue={z.moving_area ?? ""}
            hint="Kosongkan bila zona ini tidak ikut penataan fast/slow moving."
            className="sm:col-span-2"
          >
            <option value="">Tidak ditandai</option>
            {data.options.moving_areas.map((a) => (
              <option key={a.value} value={a.value}>
                {a.label}
              </option>
            ))}
          </Select>
          <Textarea name="description" label="Keterangan" defaultValue={z.description} className="sm:col-span-2" />
        </FormSection>
        <ActiveToggle checked={z.is_active} title="Status Zona" description="Zona nonaktif tidak bisa dipakai untuk penempatan barang baru." />
      </div>
    </ResourceForm>
  );
}
