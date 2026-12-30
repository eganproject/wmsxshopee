"use client";

import { useRef } from "react";
import { useRouter } from "@/lib/use-router";
import Link from "next/link";
import clsx from "clsx";
import { ArchiveBoxIcon, DocumentChartBarIcon, GiftIcon, InformationCircleIcon, MagnifyingGlassIcon, MapPinIcon, PencilSquareIcon, SparklesIcon, XMarkIcon } from "@heroicons/react/24/outline";
import type { StockBundleRow, StockCartonInfo, StockList, StockLocationRow, StockVariantRow } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { useMe } from "@/lib/me-context";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { MultiSearch } from "@/components/ui/multi-search";
import { SelectInput } from "@/components/ui/select-input";

const PATH = "/inventori/stok";
const MODES: { value: StockList["mode"]; label: string }[] = [
  { value: "variant", label: "Per SKU" },
  { value: "location", label: "Per Lokasi" },
  { value: "bundle", label: "Paket (Virtual)" },
];
const BADGE: Record<string, string> = {
  rose: "border-rose-200 bg-rose-50 text-rose-700",
  slate: "border-slate-200 bg-slate-50 text-slate-600",
  amber: "border-amber-200 bg-amber-50 text-amber-700",
  emerald: "border-emerald-200 bg-emerald-50 text-emerald-700",
};
const DOT: Record<string, string> = { rose: "bg-rose-500", slate: "bg-slate-400", amber: "bg-amber-500", emerald: "bg-emerald-500" };

/** Halaman Stok: cari (satu / banyak), filter gudang, mode per SKU / lokasi / paket, filter cepat, tabel. */
export function StockView({ data }: { data: StockList }) {
  const { query, mode, pagination } = data;

  return (
    <div className="card">
      <SearchForm data={data} />
      <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-slate-100 px-4 py-2.5">
        <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
          <div className="inline-flex rounded-lg bg-slate-100 p-0.5 text-sm" data-testid="stock-modes">
            {MODES.map((m) => (
              <Link
                key={m.value}
                href={`${PATH}${withQuery(query, { view: m.value, status: null })}`}
                className={clsx("rounded-md px-3 py-1 font-medium transition", mode === m.value ? "bg-white text-slate-900 shadow-sm" : "text-slate-600 hover:text-slate-900")}
                aria-current={mode === m.value ? "page" : undefined}
              >
                {m.label}
              </Link>
            ))}
          </div>
          {data.mode === "variant" && (
            <div className="flex flex-wrap gap-1.5 text-sm" data-testid="stock-filters">
              {[{ value: "", label: "Semua" }, ...data.options.filters].map((f) => {
                const active = (data.filter ?? "") === f.value;

                return (
                  <Link
                    key={f.value}
                    href={`${PATH}${withQuery(query, { status: f.value || null })}`}
                    className={clsx(
                      "inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 transition",
                      active ? "border-brand-200 bg-brand-50 font-medium text-brand-700" : "border-slate-200 text-slate-600 hover:border-slate-300 hover:text-slate-900",
                    )}
                    aria-current={active ? "page" : undefined}
                  >
                    {FILTER_DOT[f.value] && <span className={clsx("size-1.5 rounded-full", FILTER_DOT[f.value])} aria-hidden />}
                    {f.label}
                  </Link>
                );
              })}
            </div>
          )}
        </div>
        <Summary data={data} />
      </div>
      <div className="overflow-x-auto">
        {data.mode === "variant" && <VariantTable data={data} rows={data.rows} />}
        {data.mode === "location" && <LocationTable rows={data.rows} />}
        {data.mode === "bundle" && <BundleTable data={data} rows={data.rows} />}
      </div>
      {pagination.total > 0 && (
        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-4 py-3" data-testid="stock-footer">
          <PerPage data={data} />
          {pagination.last_page > 1 ? (
            <Pagination
              current={pagination.current_page}
              last={pagination.last_page}
              total={pagination.total}
              from={pagination.from}
              to={pagination.to}
              href={(page) => `${PATH}${withQuery(query, { page: String(page) })}`}
            />
          ) : (
            <p className="text-sm text-slate-500">
              Menampilkan {num(pagination.from ?? 0)}–{num(pagination.to ?? 0)} dari {num(pagination.total)}
            </p>
          )}
        </div>
      )}
    </div>
  );
}

const FILTER_DOT: Record<string, string> = { ordered: "bg-sky-500", short: "bg-rose-500", low: "bg-amber-500", out: "bg-slate-400" };

/** Ringkasan hasil di kanan baris filter: jumlah baris sesuai filter (pengganti kartu total). */
function Summary({ data }: { data: StockList }) {
  const total = data.pagination.total;
  const n = <span className="font-semibold text-slate-900">{num(total)}</span>;

  return (
    <p className="text-sm text-slate-500" data-testid="stock-summary">
      {data.mode === "variant" && <>{n} SKU</>}
      {data.mode === "location" && (
        <>
          {n} baris · total fisik <span className="font-semibold text-slate-900">{num(data.total_qty)}</span>
        </>
      )}
      {data.mode === "bundle" && (
        <>
          {n} paket <span className="hidden sm:inline">· stok paket dihitung dari stok tersedia barang isinya</span>
        </>
      )}
    </p>
  );
}

/** Pilihan jumlah baris per halaman; pindah ke halaman 1 saat diubah. */
function PerPage({ data }: { data: StockList }) {
  const router = useRouter();
  const current = String(data.pagination.per_page);

  return (
    <label className="flex items-center gap-2 text-sm whitespace-nowrap text-slate-500">
      Baris per halaman
      <SelectInput
        name="per_page"
        value={current}
        className="form-input w-20"
        aria-label="Baris per halaman"
        onChange={(e) => router.push(`${PATH}${withQuery(data.query, { per_page: e.target.value === "25" ? null : e.target.value })}`)}
      >
        {data.options.per_page.map((n) => (
          <option key={n} value={String(n)}>
            {n}
          </option>
        ))}
      </SelectInput>
    </label>
  );
}

const PLACEHOLDER: Record<StockList["mode"], [string, string]> = {
  variant: ["Cari SKU, barcode atau nama produk...", "Tempel banyak SKU / barcode, satu per baris."],
  location: ["Cari SKU, barcode, nama produk atau kode lokasi...", "Tempel banyak SKU / barcode / kode lokasi, satu per baris."],
  bundle: ["Cari SKU paket, nama paket atau SKU isi...", "Tempel banyak SKU paket / SKU isi, satu per baris."],
};
const ZERO_LABEL: Record<StockList["mode"], string> = { variant: "Tampilkan semua SKU", location: "Tampilkan stok 0", bundle: "Tampilkan paket nonaktif" };

function SearchForm({ data }: { data: StockList }) {
  const router = useRouter();
  const formRef = useRef<HTMLFormElement>(null);
  const { query, mode } = data;

  const submit = (form: HTMLFormElement) => {
    const params = new URLSearchParams();
    params.set("view", mode);
    if (data.filter) params.set("status", data.filter);
    if (query.per_page) params.set("per_page", query.per_page);
    for (const [key, value] of new FormData(form).entries()) {
      if (typeof value === "string" && value.trim() !== "") params.set(key, value);
    }
    router.push(`${PATH}?${params}`);
  };
  const autoSubmit = () => formRef.current && submit(formRef.current);

  return (
    <form
      ref={formRef}
      onSubmit={(e) => {
        e.preventDefault();
        submit(e.currentTarget);
      }}
      className="border-b border-slate-100 p-4"
      data-testid="stock-search"
    >
      <div className="flex flex-col gap-3 md:flex-row md:items-start">
        <MultiSearch
          defaultValue={query.search ?? ""}
          initialMulti={data.search_terms > 1 && /[\r\n]/.test(query.search ?? "")}
          placeholder={PLACEHOLDER[mode][0]}
          multiPlaceholder={PLACEHOLDER[mode][1]}
        />
        <SelectInput name="warehouse" defaultValue={query.warehouse ?? ""} className="form-input md:w-52" onChange={autoSubmit} aria-label="Gudang">
          <option value="">Semua gudang</option>
          {data.options.warehouses.map((w) => (
            <option key={w.id} value={w.id}>
              {w.code} · {w.name}
            </option>
          ))}
        </SelectInput>
        <label className="flex items-center gap-2 text-sm whitespace-nowrap text-slate-600 md:h-8">
          <input type="checkbox" name="zero" value="1" defaultChecked={query.zero === "1"} className="form-checkbox" onChange={autoSubmit} />
          {ZERO_LABEL[mode]}
        </label>
        <div className="flex gap-2">
          <button type="submit" className="btn-primary">
            <MagnifyingGlassIcon className="size-5" /> Cari
          </button>
          {data.filtered && (
            <Link href={`${PATH}?view=${mode}`} className="btn-secondary" title="Hapus semua kata kunci dan filter">
              <XMarkIcon className="size-5" /> Reset
            </Link>
          )}
        </div>
      </div>
      {data.search_terms > 1 && (
        <p className="mt-3 flex items-center gap-1 text-xs text-slate-500">
          <InformationCircleIcon className="size-4" /> Mencari {data.search_terms} kata sekaligus (cocok persis). Ditemukan {num(data.pagination.total)} baris.
        </p>
      )}
    </form>
  );
}

/**
 * Info koli di bawah angka stok: koli nyata dari tabel Koli (tautan ke daftar Koli),
 * atau perkiraan dari Isi per Koli master produk (diawali ≈) bila belum ada koli nyata.
 */
function CartonInfo({ info }: { info: StockCartonInfo | null }) {
  if (!info) return null;
  if (info.count === 0) {
    return (
      <p className="text-xs font-normal text-slate-500" title="Perkiraan dari Isi per Koli di master produk; belum ada koli nyata" data-testid="carton-estimate">
        {info.text}
      </p>
    );
  }
  const title = `${num(info.count)} koli nyata berisi ${num(info.pcs)} pcs · ${num(info.loose)} pcs di luar koli`;
  return info.url ? (
    <a href={info.url} className="block text-xs font-normal text-slate-600 hover:text-brand-700 hover:underline" title={`${title}. Buka daftar Koli`} data-testid="carton-info">
      {info.text}
    </a>
  ) : (
    <p className="text-xs font-normal text-slate-700" title={title} data-testid="carton-info">
      {info.text}
    </p>
  );
}

const th = "px-4 py-2.5 font-medium";
const td = "px-4 py-3";

function VariantTable({ data, rows }: { data: StockList; rows: StockVariantRow[] }) {
  const canViewOrders = useMe().permissions.includes("sales.view");
  const cols = data.show_sellable ? 9 : 8;
  const link = (url: string | null, value: number, className: string, title?: string) =>
    url && canViewOrders ? (
      <a href={url} className={clsx("font-medium hover:underline", className)} title={title}>
        {num(value)}
      </a>
    ) : (
      <span className={clsx("font-medium", className)} title={title}>
        {num(value)}
      </span>
    );

  return (
    <table className="min-w-full text-sm">
      <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
        <tr>
          <th className={th}>SKU</th>
          <th className={th}>Produk / Varian</th>
          <th className={clsx(th, "text-right")}>
            <span className="whitespace-nowrap">
              Fisik <Hint text="Jumlah barang yang secara fisik ada di rak gudang, termasuk yang sudah diambil picker tapi belum dikirim." />
            </span>
          </th>
          <th className={clsx(th, "text-right")}>
            <span className="whitespace-nowrap">
              Dipesan <Hint text="Stok yang sudah dicadangkan untuk pesanan Dikonfirmasi, Sedang Diambil dan Sudah Dikemas. Berkurang dari fisik saat pesanan dikirim." />
            </span>
          </th>
          <th className={clsx(th, "text-right")}>
            <span className="whitespace-nowrap">
              Tersedia <Hint text="Fisik dikurangi Dipesan. Inilah stok yang masih bisa menerima pesanan baru." />
            </span>
          </th>
          <th className={clsx(th, "text-right")}>
            <span className="whitespace-nowrap">
              Tertahan{" "}
              <Hint text="Jumlah barang di pesanan Draft yang belum mencadangkan stok, misalnya gagal dikonfirmasi karena stok kurang atau SKU belum terhubung. Lengkapi stok atau SKU, lalu konfirmasi pesanan draftnya." />
            </span>
          </th>
          {data.show_sellable && (
            <th className={clsx(th, "text-right")}>
              Stok{" "}
              <span className="whitespace-nowrap">
                Jual <Hint text="Stok yang dikirim ke Shopee / TikTok: tersedia di gudang ini ditambah jatah gudang cadangan dan barang yang sedang dalam perjalanan." />
              </span>
            </th>
          )}
          <th className={th}>
            <span className="whitespace-nowrap">
              Status <Hint text="Aman: stok cukup. Menipis: tersedia sama atau di bawah stok minimum. Habis: tidak ada stok tersedia. Kurang: pesanan melebihi stok tersedia." />
            </span>
          </th>
          <th className={clsx(th, "text-right")}>Aksi</th>
        </tr>
      </thead>
      <tbody className="divide-y divide-slate-100">
        {rows.map((row) => (
          <tr key={row.id} className="hover:bg-slate-50/60" data-testid="stock-row">
            <td className={clsx(td, "whitespace-nowrap")}>
              <a href={row.card_url} className="font-mono font-medium text-slate-900 hover:text-brand-700 hover:underline" title="Buka kartu stok">
                {row.sku}
              </a>
            </td>
            <td className={clsx(td, "cell-wrap max-w-md")}>
              <p className="line-clamp-2 font-medium text-slate-900" title={row.product ?? undefined}>
                {row.product}
              </p>
              {row.name && <p className="truncate text-xs text-slate-500">{row.name}</p>}
            </td>
            <td className={clsx(td, "text-right whitespace-nowrap tabular-nums", row.on_hand > 0 ? "text-slate-900" : "text-slate-400")}>
              {num(row.on_hand)}
              <a href={row.location_url} className="block text-xs text-slate-500 hover:text-brand-700 hover:underline" title="Lihat rincian per lokasi bin">
                {num(row.location_count)} lokasi
              </a>
              <CartonInfo info={row.carton} />
            </td>
            <td className={clsx(td, "text-right whitespace-nowrap tabular-nums")}>
              {row.reserved > 0 ? (
                <>
                  {link(row.orders_url, row.reserved, "text-sky-700", `Belum diambil: ${num(row.reserved_waiting)} · Sudah diambil / dikemas: ${num(row.reserved_picked)}`)}
                  {row.reserved_picked > 0 && <p className="text-xs text-slate-500">{num(row.reserved_picked)} sudah diambil</p>}
                </>
              ) : (
                <span className="text-slate-400">0</span>
              )}
            </td>
            <td className={clsx(td, "text-right whitespace-nowrap tabular-nums")}>
              <span className={clsx("text-base font-semibold", row.available > 0 ? "text-slate-900" : "text-rose-600")}>{num(row.available)}</span>{" "}
              <span className="text-xs text-slate-500">{row.unit}</span>
            </td>
            <td className={clsx(td, "text-right whitespace-nowrap tabular-nums")}>
              {row.held > 0 ? link(row.drafts_url, row.held, "text-amber-700", "Pesanan draft") : <span className="text-slate-400">0</span>}
            </td>
            {data.show_sellable && <td className={clsx(td, "text-right whitespace-nowrap tabular-nums text-slate-700")}>{num(row.sellable ?? 0)}</td>}
            <td className={clsx(td, "whitespace-nowrap")}>
              <span className={clsx("inline-flex cursor-help items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px] font-medium", BADGE[row.status.color])} title={row.status.hint}>
                <span className={clsx("size-1.5 rounded-full", DOT[row.status.color])} aria-hidden />
                {row.status.label}
              </span>
              {row.minimum !== null && <p className="mt-0.5 text-[11px] text-slate-500">Min. {num(row.minimum)}</p>}
            </td>
            <td className={td}>
              <div className="flex items-center justify-end gap-1">
                <a href={row.location_url} className="btn-icon" title="Lihat per lokasi">
                  <MapPinIcon className="size-5" />
                </a>
                <a href={row.card_url} className="btn-icon" title="Kartu stok">
                  <DocumentChartBarIcon className="size-5" />
                </a>
              </div>
            </td>
          </tr>
        ))}
        {rows.length === 0 &&
          (data.query.search || data.filter ? (
            <EmptyState colSpan={cols} icon={MagnifyingGlassIcon} title="Tidak ada SKU yang cocok" description="Ubah kata kunci atau filter status." />
          ) : (
            <EmptyState colSpan={cols} icon={ArchiveBoxIcon} title="Belum ada stok" description="Stok bertambah saat Penerimaan Barang dikonfirmasi atau lewat Impor Stok Awal." />
          ))}
      </tbody>
    </table>
  );
}

function LocationTable({ rows }: { rows: StockLocationRow[] }) {
  return (
    <table className="min-w-full text-sm">
      <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
        <tr>
          <th className={th}>SKU</th>
          <th className={th}>Produk / Varian</th>
          <th className={th}>Gudang</th>
          <th className={th}>
            <span className="whitespace-nowrap">
              Lokasi <Hint text="Kode lokasi bin. Tanpa bin berarti stok sudah tercatat di gudang tapi belum ditaruh di rak." />
            </span>
          </th>
          <th className={clsx(th, "text-right")}>
            <span className="whitespace-nowrap">
              Fisik <Hint text="Jumlah barang yang ada di lokasi bin ini." />
            </span>
          </th>
          <th className={clsx(th, "text-right")}>
            Sudah{" "}
            <span className="whitespace-nowrap">
              Diambil <Hint text="Barang di bin ini yang sudah dialokasikan ke picking pesanan (sedang diambil / sudah dikemas) tapi belum dikirim." />
            </span>
          </th>
          <th className={clsx(th, "text-right")}>
            <span className="whitespace-nowrap">
              Bebas <Hint text="Fisik dikurangi Sudah Diambil. Jumlah yang masih boleh dipindah, ditransfer atau diambil untuk pesanan lain." />
            </span>
          </th>
          <th className={clsx(th, "text-right")}>Aksi</th>
        </tr>
      </thead>
      <tbody className="divide-y divide-slate-100">
        {rows.map((s) => (
          <tr key={s.id} className="hover:bg-slate-50/60" data-testid="stock-row">
            <td className="px-4 py-3 font-mono font-medium text-slate-900">{s.sku}</td>
            <td className="cell-wrap px-4 py-3">
              <p className="font-medium text-slate-900">{s.product}</p>
              {s.name && <p className="text-xs text-slate-500">{s.name}</p>}
            </td>
            <td className="px-4 py-3 whitespace-nowrap text-slate-600">{s.warehouse}</td>
            <td className={clsx("px-4 py-3 whitespace-nowrap", s.location ? "font-mono text-slate-700" : "text-slate-400")}>{s.location ?? "Tanpa bin"}</td>
            <td className={clsx("px-4 py-3 text-right font-semibold whitespace-nowrap tabular-nums", s.qty > 0 ? "text-slate-900" : "text-slate-400")}>
              {num(s.qty)} <span className="text-xs font-normal text-slate-500">{s.unit}</span>
              <CartonInfo info={s.carton} />
            </td>
            <td className={clsx("px-4 py-3 text-right tabular-nums", s.picked > 0 ? "text-sky-700" : "text-slate-400")}>{num(s.picked)}</td>
            <td className={clsx("px-4 py-3 text-right font-semibold tabular-nums", s.free > 0 ? "text-slate-900" : s.free === 0 ? "text-slate-400" : "text-rose-600")}>{num(s.free)}</td>
            <td className="px-4 py-3">
              <div className="flex items-center justify-end gap-1">
                <a href={s.card_url} className="btn-icon" title="Kartu stok">
                  <DocumentChartBarIcon className="size-5" />
                </a>
              </div>
            </td>
          </tr>
        ))}
        {rows.length === 0 && <EmptyState colSpan={8} icon={ArchiveBoxIcon} title="Belum ada stok" description="Stok bertambah saat Penerimaan Barang dikonfirmasi atau lewat Impor Stok Awal." />}
      </tbody>
    </table>
  );
}

function BundleTable({ data, rows }: { data: StockList; rows: StockBundleRow[] }) {
  const canViewOrders = useMe().permissions.includes("sales.view");
  const cols = data.show_sellable ? 7 : 6;

  return (
    <table className="min-w-full text-sm">
      <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
        <tr>
          <th className={th}>SKU Paket</th>
          <th className={th}>Paket / Isi</th>
          <th className={clsx(th, "text-right")}>
            <span className="whitespace-nowrap">
              Dipesan <Hint text="Jumlah paket di pesanan Dikonfirmasi, Sedang Diambil dan Sudah Dikemas. Stok barang isinya sudah dicadangkan." />
            </span>
          </th>
          <th className={clsx(th, "text-right")}>
            <span className="whitespace-nowrap">
              Tersedia <Hint text="Jumlah paket yang masih bisa dipenuhi dari stok tersedia barang isinya. Dibatasi oleh barang isi yang paling sedikit (pembatas)." />
            </span>
          </th>
          {data.show_sellable && (
            <th className={clsx(th, "text-right")}>
              Stok{" "}
              <span className="whitespace-nowrap">
                Jual <Hint text="Stok paket yang dikirim ke Shopee / TikTok, dihitung dari stok jual barang isinya termasuk jatah gudang cadangan." />
              </span>
            </th>
          )}
          <th className={th}>Status</th>
          <th className={clsx(th, "text-right")}>Aksi</th>
        </tr>
      </thead>
      <tbody className="divide-y divide-slate-100">
        {rows.map((b) => (
          <tr key={b.id} className="hover:bg-slate-50/60" data-testid="stock-row">
            <td className="px-4 py-3 align-top">
              <p className="font-mono font-medium text-slate-900">{b.sku}</p>
              <span
                className="mt-1 inline-flex cursor-help items-center gap-1 rounded-full border border-violet-200 bg-violet-50 px-2 py-0.5 text-[11px] font-medium text-violet-700"
                title="Paket tidak punya stok fisik sendiri. Stoknya dihitung dari barang isinya, dan saat paket terjual yang berkurang adalah stok barang isi."
              >
                <SparklesIcon className="size-3.5" /> Virtual
              </span>
            </td>
            <td className="cell-wrap px-4 py-3 align-top">
              <p className="font-medium text-slate-900">{b.name}</p>
              <ul className="mt-1 space-y-0.5 text-xs text-slate-500">
                {b.items.map((item, i) => (
                  <li key={i} className={clsx(item.limiting && "text-rose-600")}>
                    <a href={item.stock_url} className="font-mono hover:underline" title="Lihat stok barang ini">
                      {item.sku}
                    </a>{" "}
                    × {item.qty} · tersedia {num(item.available)} {item.unit}{" "}
                    {item.limiting && (
                      <span
                        className="cursor-help underline decoration-dotted underline-offset-2"
                        title="Barang isi ini yang paling sedikit, sehingga membatasi jumlah paket yang bisa dijual. Tambah stok barang ini untuk menaikkan stok paket."
                      >
                        (pembatas)
                      </span>
                    )}
                  </li>
                ))}
              </ul>
            </td>
            <td className="px-4 py-3 text-right align-top tabular-nums">
              {b.reserved > 0 ? (
                b.orders_url && canViewOrders ? (
                  <a href={b.orders_url} className="font-medium text-sky-700 hover:underline">
                    {num(b.reserved)}
                  </a>
                ) : (
                  <span className="font-medium text-sky-700">{num(b.reserved)}</span>
                )
              ) : (
                <span className="text-slate-400">0</span>
              )}
            </td>
            <td className={clsx("px-4 py-3 text-right align-top font-semibold whitespace-nowrap tabular-nums", b.available > 0 ? "text-slate-900" : "text-rose-600")}>
              {num(b.available)} <span className="text-xs font-normal text-slate-500">paket</span>
            </td>
            {data.show_sellable && <td className="px-4 py-3 text-right align-top tabular-nums text-slate-700">{num(b.sellable ?? 0)}</td>}
            <td className="px-4 py-3 align-top">
              {!b.is_active ? (
                <span className="inline-flex rounded-full border border-slate-200 px-2 py-0.5 text-[11px] text-slate-600">Nonaktif</span>
              ) : b.available > 0 ? (
                <span className="inline-flex rounded-full border border-emerald-200 px-2 py-0.5 text-[11px] text-emerald-700">Aman</span>
              ) : (
                <span className="inline-flex rounded-full border border-slate-200 px-2 py-0.5 text-[11px] text-slate-600">Habis</span>
              )}
            </td>
            <td className="px-4 py-3 align-top">
              <div className="flex items-center justify-end gap-1">
                {b.edit_url && (
                  <a href={b.edit_url} className="btn-icon" title="Ubah isi paket">
                    <PencilSquareIcon className="size-5" />
                  </a>
                )}
              </div>
            </td>
          </tr>
        ))}
        {rows.length === 0 && <EmptyState colSpan={cols} icon={GiftIcon} title="Belum ada produk paket" description="Buat paket di Master Data → Produk Paket, atau impor dari Excel." />}
      </tbody>
    </table>
  );
}
