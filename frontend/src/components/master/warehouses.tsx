"use client";

import { useState } from "react";
import { AppLink } from "@/components/ui/app-link";
import {
    ArchiveBoxIcon,
    BuildingOffice2Icon,
    LinkIcon,
    PlusIcon,
    QrCodeIcon,
} from "@heroicons/react/24/outline";
import type { WarehouseForm, WarehouseList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { StatusBadge, STATUS_HINT } from "./master-page";
import {
    DeleteButton,
    EditLink,
    ListFilters,
    ListFooter,
    StatusSelect,
} from "./list-tools";
import {
    ActiveToggle,
    FormSection,
    Input,
    ResourceForm,
    Select,
    Textarea,
} from "@/components/forms/resource-form";

const PATH = "/master/gudang";
const th = "h-8 px-4 py-0 font-normal";
const countLink =
    "font-medium text-slate-900 underline decoration-slate-300 underline-offset-2 hover:decoration-slate-900";

export function WarehousesView({ data }: { data: WarehouseList }) {
    const { query, can } = data;

    return (
        <div className="card">
            <ListFilters
                path={PATH}
                search={query.search ?? ""}
                placeholder="Cari kode, nama, atau kota..."
                filtered={data.filtered}
            >
                <StatusSelect
                    value={query.status ?? ""}
                    options={data.options.statuses}
                />
            </ListFilters>
            <div className="overflow-x-auto">
                <table className="min-w-full text-sm">
                    <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
                        <tr>
                            <th className={th}>Gudang</th>
                            <th className={th}>Lokasi</th>
                            <th className={th}>Penanggung Jawab</th>
                            <th className={`${th} text-center`}>
                                <span className="whitespace-nowrap">
                                    Zona{" "}
                                    <Hint text="Jumlah zona (area) di gudang ini." />
                                </span>
                            </th>
                            <th className={`${th} text-center`}>
                                <span className="whitespace-nowrap">
                                    Rak{" "}
                                    <Hint text="Jumlah rak di gudang ini." />
                                </span>
                            </th>
                            <th className={`${th} text-center`}>
                                <span className="whitespace-nowrap">
                                    Bin{" "}
                                    <Hint text="Jumlah lokasi bin tempat menyimpan barang." />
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
                        {data.rows.map((w) => (
                            <tr
                                key={w.id}
                                className="hover:bg-slate-50/60"
                                data-testid="row"
                            >
                                <td className="cell-wrap px-4 py-2.5">
                                    <p className="font-medium text-slate-900">
                                        {w.name}
                                    </p>
                                    <p className="font-mono text-xs text-slate-500">
                                        {w.code}
                                    </p>
                                    {w.supply && (
                                        <span
                                            className="mt-1 inline-flex items-center gap-1 rounded-full bg-sky-50 px-2 py-0.5 text-xs text-sky-700"
                                            title="Stok gudang cadangan ikut dijual ke marketplace"
                                        >
                                            <LinkIcon className="size-3.5" />{" "}
                                            Cadangan: {w.supply}
                                        </span>
                                    )}
                                    {w.receiving && (
                                        <span
                                            className="mt-1 ml-1 inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-700"
                                            title="Alur penerimaan gudang ini (diatur di form Gudang)"
                                        >
                                            <ArchiveBoxIcon className="size-3.5" />{" "}
                                            Terima: {w.receiving}
                                        </span>
                                    )}
                                </td>
                                <td className="px-4 py-2.5 text-slate-600">
                                    {w.location ?? "—"}
                                </td>
                                <td className="px-4 py-2.5 text-slate-600">
                                    {w.pic_name ?? "—"}
                                    {w.phone && (
                                        <p className="text-xs text-slate-400">
                                            {w.phone}
                                        </p>
                                    )}
                                </td>
                                <td className="px-4 py-2.5 text-center">
                                    <AppLink
                                        href={w.zones_url}
                                        className={countLink}
                                    >
                                        {w.zones_count}
                                    </AppLink>
                                </td>
                                <td className="px-4 py-2.5 text-center">
                                    <AppLink
                                        href={w.racks_url}
                                        className={countLink}
                                    >
                                        {w.racks_count}
                                    </AppLink>
                                </td>
                                <td className="px-4 py-2.5 text-center">
                                    <AppLink
                                        href={w.locations_url}
                                        className={countLink}
                                    >
                                        {w.locations_count}
                                    </AppLink>
                                </td>
                                <td className="px-4 py-2.5">
                                    <StatusBadge active={w.is_active} />
                                </td>
                                <td className="px-4 py-2.5">
                                    <div className="flex items-center justify-end gap-1">
                                        {can.edit && (
                                            <EditLink href={w.edit_url} />
                                        )}
                                        {can.delete && (
                                            <DeleteButton
                                                url={`/api/master/warehouses/${w.id}`}
                                                title="Hapus gudang?"
                                                message={`Gudang ${w.name} akan dihapus permanen.`}
                                            />
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ))}
                        {data.rows.length === 0 && (
                            <EmptyState
                                colSpan={8}
                                icon={BuildingOffice2Icon}
                                title="Belum ada gudang"
                                description="Tambahkan gudang pertama untuk mulai menyusun zona, rak, dan lokasi bin."
                            />
                        )}
                    </tbody>
                </table>
            </div>
            {data.pagination.last_page > 1 && (
                <ListFooter>
                    <Pagination
                        {...data.pagination}
                        current={data.pagination.current_page}
                        last={data.pagination.last_page}
                        href={(page) =>
                            `${PATH}${withQuery(query, { page: String(page) })}`
                        }
                    />
                </ListFooter>
            )}
        </div>
    );
}

export function WarehouseButtons({ data }: { data: WarehouseList }) {
    return (
        <>
            <a href={data.urls.labels} className="btn-secondary">
                <QrCodeIcon className="size-5" /> Cetak Label Lokasi
            </a>
            {data.can.create && (
                <AppLink href={data.urls.create} className="btn-primary">
                    <PlusIcon className="size-5" /> Tambah Gudang
                </AppLink>
            )}
        </>
    );
}

export function WarehouseFormView({ data }: { data: WarehouseForm }) {
    const { record: w } = data;
    const edit = w.id !== null;
    // Pilihan simpan koli utuh hanya berarti bila koli berlabel (punya kode).
    const [label, setLabel] = useState(w.carton_label);
    const [putaway, setPutaway] = useState(w.receiving_putaway);

    return (
        <ResourceForm
            action={
                edit
                    ? `/api/master/warehouses/${w.id}`
                    : "/api/master/warehouses"
            }
            method={edit ? "PUT" : "POST"}
            back={data.urls.back}
            submitLabel="Simpan Gudang"
            title={edit ? "Simpan perubahan gudang" : "Simpan gudang baru"}
        >
            <div className="space-y-6">
                <FormSection title="Informasi Gudang">
                    <Input
                        name="code"
                        label="Kode Gudang"
                        tip="Kode singkat yang muncul di dokumen, filter dan nomor transaksi. Sebaiknya tidak diganti setelah dipakai."
                        defaultValue={w.code}
                        placeholder="cth. JKT01"
                        hint="Huruf, angka, - dan _. Otomatis huruf kapital."
                        uppercase
                        required
                    />
                    <Input
                        name="name"
                        label="Nama Gudang"
                        defaultValue={w.name}
                        placeholder="cth. Gudang Utama Jakarta"
                        required
                    />
                    <Input
                        name="pic_name"
                        label="Penanggung Jawab"
                        tip="Orang yang bertanggung jawab atas gudang ini. Hanya sebagai informasi kontak."
                        defaultValue={w.pic_name}
                        placeholder="cth. Budi Santoso"
                    />
                    <Input
                        name="phone"
                        label="No. Telepon"
                        defaultValue={w.phone}
                        placeholder="08xxxxxxxxxx"
                    />
                </FormSection>
                <FormSection
                    title="Alamat"
                    description="Dipakai sebagai alamat pickup kurir."
                    cols={3}
                >
                    <Textarea
                        name="address"
                        label="Alamat Lengkap"
                        defaultValue={w.address}
                        className="sm:col-span-3"
                    />
                    <Input
                        name="city"
                        label="Kota / Kabupaten"
                        defaultValue={w.city}
                    />
                    <Input
                        name="province"
                        label="Provinsi"
                        defaultValue={w.province}
                    />
                    <Input
                        name="postal_code"
                        label="Kode Pos"
                        defaultValue={w.postal_code}
                        inputProps={{ inputMode: "numeric" }}
                    />
                </FormSection>
                <FormSection
                    title="Gudang Cadangan (Gudang Besar)"
                    description="Isi bila gudang ini gudang kecil untuk proses pesanan dan punya gudang besar sebagai stok cadangan. Pesanan tetap diambil dari gudang ini, tapi stok yang dikirim ke Shopee/TikTok = stok gudang ini + stok gudang cadangan + yang sedang dalam perjalanan. Kosongkan untuk gudang biasa."
                >
                    <Select
                        name="supply_warehouse_id"
                        label="Gudang Cadangan"
                        tip="Gudang besar yang menyimpan stok cadangan untuk gudang ini. Pesanan tetap diambil dari gudang ini, tapi stok yang dikirim ke Shopee / TikTok ikut menghitung stok gudang cadangan. Kekurangan diisi lewat Transfer Antar Gudang."
                        defaultValue={w.supply_warehouse_id ?? ""}
                    >
                        <option value="">Tidak ada (gudang biasa)</option>
                        {data.options.supply.map((o) => (
                            <option key={o.id} value={o.id}>
                                {o.code} · {o.name}
                                {o.is_active ? "" : " (nonaktif)"}
                            </option>
                        ))}
                    </Select>
                    <Input
                        name="supply_stock_percent"
                        type="number"
                        label="Stok Cadangan yang Dijual (%)"
                        tip="Persentase stok gudang cadangan yang ikut dijual di marketplace. Pakai angka di bawah 100 sebagai pengaman supaya tidak oversell selama barang belum ditransfer."
                        defaultValue={w.supply_stock_percent}
                        hint="Buffer aman. Contoh 90 = hanya 90% stok gudang cadangan yang ikut dijual."
                        inputProps={{ min: 0, max: 100 }}
                    />
                </FormSection>
                <FormSection
                    title="Alur Penerimaan"
                    description="Cara gudang ini menerima barang dari supplier. Setiap gudang bisa berbeda; gudang lain tidak terpengaruh. Nilai bawaan sama dengan alur yang sudah berjalan sekarang."
                >
                    <Select
                        name="receiving_putaway"
                        label="Naik Rak (Putaway)"
                        tip="Tahap terpisah: saat Terima stok masuk Area Terima (tidak dipakai picking), lalu petugas Android scan koli / SKU dan scan rak di menu Putaway. Dokumen berstatus Menunggu Putaway sampai semua barang naik rak."
                        hint={data.options.putaway_modes
                            .map((u) => `${u.label}: ${u.hint}`)
                            .join(" ")}
                        selectProps={{
                            value: putaway,
                            onChange: (e) =>
                                setPutaway(
                                    e.target
                                        .value as WarehouseForm["record"]["receiving_putaway"],
                                ),
                        }}
                    >
                        {data.options.putaway_modes.map((u) => (
                            <option key={u.value} value={u.value}>
                                {u.label}
                            </option>
                        ))}
                    </Select>
                    {putaway === "staged" ? (
                        <Select
                            name="putaway_rack_scan"
                            label="Scan Rak saat Putaway"
                            tip="Wajib scan: rak hanya boleh discan dari labelnya. Daftar: boleh pilih rak dari daftar. Boleh dilewati: rak dikosongkan, stok jadi Tanpa bin."
                            defaultValue={w.putaway_rack_scan}
                            hint={data.options.rack_scans
                                .map((u) => `${u.label}: ${u.hint}`)
                                .join(" ")}
                        >
                            {data.options.rack_scans.map((u) => (
                                <option key={u.value} value={u.value}>
                                    {u.label}
                                </option>
                            ))}
                        </Select>
                    ) : (
                        <Select
                            name="receiving_bin_required"
                            label="Lokasi Bin"
                            tip="Wajib: penerimaan tidak bisa disimpan bila ada baris tanpa lokasi bin, dan petugas Android harus scan rak untuk tiap barang."
                            defaultValue={w.receiving_bin_required ? "1" : "0"}
                        >
                            <option value="0">Boleh kosong (Tanpa bin)</option>
                            <option value="1">Wajib diisi</option>
                        </Select>
                    )}
                    <Select
                        name="receiving_approval"
                        label="Persetujuan"
                        tip="Perlu: tombol Terima hanya mengajukan (Menunggu Persetujuan); stok masuk setelah pemegang hak Setujui Penerimaan menyetujui. Ditolak = kembali Draft dengan catatan."
                        defaultValue={w.receiving_approval ? "1" : "0"}
                    >
                        <option value="0">Tidak perlu</option>
                        <option value="1">
                            Perlu, stok masuk setelah disetujui
                        </option>
                    </Select>
                    <Select
                        name="carton_label"
                        label="Label Koli"
                        tip="Berlaku untuk baris penerimaan yang diisi sebagai koli (tombol koli di tiap baris; bisa dicampur dengan baris pcs). Tanpa label: koli hanya alat hitung. Cetak QR Optima: tiap koli diberi kode (GRyymm-nnn-Kxx) dan label QR yang membuka halaman isi koli. Scan QR yang ada: petugas scan QR koli dari supplier/sistem lama di tiap koli."
                        hint={data.options.carton_labels
                            .map((u) => `${u.label}: ${u.hint}`)
                            .join(" ")}
                        selectProps={{
                            value: label,
                            onChange: (e) =>
                                setLabel(
                                    e.target
                                        .value as WarehouseForm["record"]["carton_label"],
                                ),
                        }}
                    >
                        {data.options.carton_labels.map((u) => (
                            <option key={u.value} value={u.value}>
                                {u.label}
                            </option>
                        ))}
                    </Select>
                    {label !== "none" && (
                        <Select
                            name="carton_storage"
                            label="Simpan Sebagai"
                            tip="Koli utuh di rak: koli tetap tercatat berisi (bisa diambil sebagian / dipindah rak lewat scan). Pcs di bin: koli dibuka saat diterima, isinya langsung jadi pcs di bin."
                            defaultValue={w.carton_storage}
                            hint={data.options.carton_storages
                                .map((u) => `${u.label}: ${u.hint}`)
                                .join(" ")}
                        >
                            {data.options.carton_storages.map((u) => (
                                <option key={u.value} value={u.value}>
                                    {u.label}
                                </option>
                            ))}
                        </Select>
                    )}
                </FormSection>
                <ActiveToggle
                    checked={w.is_active}
                    title="Status Gudang"
                    description="Gudang nonaktif tidak bisa dipakai untuk transaksi baru."
                />
                <div className="card p-5">
                    <Textarea
                        name="notes"
                        label="Catatan"
                        defaultValue={w.notes}
                    />
                </div>
            </div>
        </ResourceForm>
    );
}
