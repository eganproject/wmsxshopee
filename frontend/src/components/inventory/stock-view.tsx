"use client";

import { useRef } from "react";
import { useRouter } from "next/navigation";
import Link from "next/link";
import clsx from "clsx";
import {
  ArchiveBoxIcon,
  DocumentChartBarIcon,
  FunnelIcon,
  GiftIcon,
  InformationCircleIcon,
  MagnifyingGlassIcon,
  MapPinIcon,
  PencilSquareIcon,
  SparklesIcon,
  XMarkIcon,
} from "@heroicons/react/24/outline";
import type { StockBundleRow, StockList, StockLocationRow, StockVariantRow } from "@/lib/types";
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
  rose: "border-rose-200 text-rose-700",
  slate: "border-slate-200 text-slate-600",
  amber: "border-amber-200 text-amber-700",
  emerald: "border-emerald-200 text-emerald-700",
};

/** Halaman Stok: ringkasan, cari (satu / banyak), filter gudang, mode per SKU / lokasi / paket. */
export function StockView({ data }: { data: StockList }) {
  const { query, mode } = data;

  return (
    <>
      {data.mode === "variant" && <Totals data={data} />}
      <div className="card">
        <SearchForm data={data} />
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">
          <div className="flex flex-wrap items-center gap-3">
            <div className="inline-flex rounded-lg border border-slate-200 p-0.5 text-sm" data-testid="stock-modes">
              {MODES.map((m) => (
                <Link
                  key={m.value}
                  href={`${PATH}${withQuery(query, { view: m.value, status: null })}`}
                  className={clsx("rounded-md px-3 py-1.5 font-medium transition", mode === m.value ? "bg-brand-50 text-brand-700" : "text-slate-600 hover:text-slate-900")}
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
                        "rounded-full border px-3 py-1 transition",
                        active ? "border-brand-200 bg-brand-50 font-medium text-brand-700" : "border-slate-200 text-slate-600 hover:text-slate-900",
                      )}
                    >
                      {f.label}
                    </Link>
                  );
                })}
              </div>
            )}
          </div>
          {data.mode === "bundle" && <p className="text-sm text-slate-500">Paket tidak punya stok sendiri. Angkanya dihitung dari stok tersedia barang isinya.</p>}
          {data.mode === "location" && (
            <p className="text-sm text-slate-500">
              Total: <span className="font-semibold text-slate-900">{num(data.total_qty)}</span>
            </p>
          )}
        </div>
        <div className="overflow-x-auto">
          {data.mode === "variant" && <VariantTable data={data} rows={data.rows} />}
          {data.mode === "location" && <LocationTable rows={data.rows} />}
          {data.mode === "bundle" && <BundleTable data={data} rows={data.rows} />}
        </div>
        {data.pagination.last_page > 1 && (
          <div className="border-t border-slate-100 px-5 py-4">
            <Pagination
              current={data.pagination.current_page}
              last={data.pagination.last_page}
              total={data.pagination.total}
              from={data.pagination.from}
              to={data.pagination.to}
              href={(page) => `${PATH}${withQuery(query, { page: String(page) })}`}
            />
          </div>
        )}
      </div>
    </>
  );
}

function Totals({ data }: { data: Extract<StockList, { mode: "variant" }> }) {
  const t = data.totals;

  return (
    <div className="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4" data-testid="stock-totals">
      <div className="card p-4">
        <p className="text-xs text-slate-500">
          <span className="whitespace-nowrap">
            Fisik <Hint text="Jumlah barang yang secara fisik ada di rak gudang, termasuk yang sudah diambil picker tapi belum dikirim." />
          </span>
        </p>
        <p className="mt-1 text-xl font-semibold tabular-nums text-slate-900">{num(t.on_hand)}</p>
        <p className="text-xs text-slate-500">{num(t.skus)} SKU ditampilkan</p>
      </div>
      <div className="card p-4">
        <p className="text-xs text-slate-500">
          <span className="whitespace-nowrap">
            Dipesan <Hint text="Stok yang sudah dicadangkan untuk pesanan Dikonfirmasi, Sedang Diambil dan Sudah Dikemas. Berkurang dari fisik saat pesanan dikirim." />
          </span>
        </p>
        <p className="mt-1 text-xl font-semibold tabular-nums text-sky-700">{num(t.reserved)}</p>
        <p className="text-xs text-slate-500">Dicadangkan pesanan yang belum dikirim</p>
      </div>
      <div className="card p-4">
        <p className="text-xs text-slate-500">
          <span className="whitespace-nowrap">
            Tersedia <Hint text="Fisik dikurangi Dipesan. Inilah stok yang masih bisa menerima pesanan baru." />
          </span>
        </p>
        <p className={clsx("mt-1 text-xl font-semibold tabular-nums", t.available > 0 ? "text-emerald-700" : "text-rose-600")}>{num(t.available)}</p>
        <p className="text-xs text-slate-500">Fisik − Dipesan {t.held > 0 && <>· {num(t.held)} tertahan di draft</>}</p>
      </div>
      <Link href={`${PATH}${withQuery(data.query, { status: "short" })}`} className="card block p-4 transition hover:border-rose-200">
        <p className="text-xs text-slate-500">
          SKU Kurang{" "}
          <span className="whitespace-nowrap">
            Stok <Hint text="Jumlah SKU yang pesanannya (termasuk draft) melebihi stok tersedia. Klik untuk melihat daftarnya. Terima barang dari supplier atau transfer dari gudang lain." />
          </span>
        </p>
        <p className={clsx("mt-1 text-xl font-semibold tabular-nums", t.short > 0 ? "text-rose-600" : "text-slate-900")}>{num(t.short)} SKU</p>
        <p className="text-xs text-slate-500">Pesanan melebihi stok tersedia</p>
      </Link>
    </div>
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
        <label className="flex items-center gap-2 text-sm whitespace-nowrap text-slate-600 md:h-10">
          <input type="checkbox" name="zero" value="1" defaultChecked={query.zero === "1"} className="form-checkbox" onChange={autoSubmit} />
          {ZERO_LABEL[mode]}
        </label>
        <div className="flex gap-2">
          <button type="submit" className="btn-secondary">
            <FunnelIcon className="size-5" /> Filter
          </button>
          {data.filtered && (
            <Link href={`${PATH}?view=${mode}`} className="btn-icon" title="Reset filter">
              <XMarkIcon className="size-5" />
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

const th = "px-5 py-3";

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
            <td className="px-5 py-3.5 font-mono font-medium text-slate-900">{row.sku}</td>
            <td className="cell-wrap px-5 py-3.5">
              <p className="font-medium text-slate-900">{row.product}</p>
              {row.name && <p className="text-xs text-slate-500">{row.name}</p>}
            </td>
            <td className={clsx("px-5 py-3.5 text-right tabular-nums", row.on_hand > 0 ? "text-slate-900" : "text-slate-400")}>
              {num(row.on_hand)}
              <p className="text-xs text-slate-500">{row.location_count} lokasi</p>
            </td>
            <td className="px-5 py-3.5 text-right tabular-nums">
              {row.reserved > 0 ? (
                <>
                  {link(row.orders_url, row.reserved, "text-sky-700", `Belum diambil: ${num(row.reserved_waiting)} · Sudah diambil / dikemas: ${num(row.reserved_picked)}`)}
                  {row.reserved_picked > 0 && <p className="text-xs text-slate-500">{num(row.reserved_picked)} sudah diambil</p>}
                </>
              ) : (
                <span className="text-slate-400">0</span>
              )}
            </td>
            <td className={clsx("px-5 py-3.5 text-right font-semibold tabular-nums", row.available > 0 ? "text-slate-900" : "text-rose-600")}>
              {num(row.available)} <span className="text-xs font-normal text-slate-500">{row.unit}</span>
              {row.cartons && <p className="text-xs font-normal text-slate-500">{row.cartons}</p>}
            </td>
            <td className="px-5 py-3.5 text-right tabular-nums">{row.held > 0 ? link(row.drafts_url, row.held, "text-amber-700", "Pesanan draft") : <span className="text-slate-400">0</span>}</td>
            {data.show_sellable && <td className="px-5 py-3.5 text-right tabular-nums text-slate-700">{num(row.sellable ?? 0)}</td>}
            <td className="px-5 py-3.5">
              <span className={clsx("inline-flex cursor-help items-center rounded-full border px-2 py-0.5 text-[11px] whitespace-nowrap", BADGE[row.status.color])} title={row.status.hint}>
                {row.status.label}
              </span>
              {row.minimum !== null && <p className="mt-0.5 text-[11px] text-slate-500">Min. {num(row.minimum)}</p>}
            </td>
            <td className="px-5 py-3.5">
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
            <td className="px-5 py-3.5 font-mono font-medium text-slate-900">{s.sku}</td>
            <td className="cell-wrap px-5 py-3.5">
              <p className="font-medium text-slate-900">{s.product}</p>
              {s.name && <p className="text-xs text-slate-500">{s.name}</p>}
            </td>
            <td className="px-5 py-3.5 text-slate-600">{s.warehouse}</td>
            <td className={clsx("px-5 py-3.5", s.location ? "font-mono text-slate-700" : "text-slate-400")}>{s.location ?? "Tanpa bin"}</td>
            <td className={clsx("px-5 py-3.5 text-right font-semibold tabular-nums", s.qty > 0 ? "text-slate-900" : "text-slate-400")}>
              {num(s.qty)} <span className="text-xs font-normal text-slate-500">{s.unit}</span>
              {s.cartons && <p className="text-xs font-normal text-slate-500">{s.cartons}</p>}
            </td>
            <td className={clsx("px-5 py-3.5 text-right tabular-nums", s.picked > 0 ? "text-sky-700" : "text-slate-400")}>{num(s.picked)}</td>
            <td className={clsx("px-5 py-3.5 text-right font-semibold tabular-nums", s.free > 0 ? "text-slate-900" : s.free === 0 ? "text-slate-400" : "text-rose-600")}>{num(s.free)}</td>
            <td className="px-5 py-3.5">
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
            <td className="px-5 py-3.5 align-top">
              <p className="font-mono font-medium text-slate-900">{b.sku}</p>
              <span
                className="mt-1 inline-flex cursor-help items-center gap-1 rounded-full border border-violet-200 bg-violet-50 px-2 py-0.5 text-[11px] font-medium text-violet-700"
                title="Paket tidak punya stok fisik sendiri. Stoknya dihitung dari barang isinya, dan saat paket terjual yang berkurang adalah stok barang isi."
              >
                <SparklesIcon className="size-3.5" /> Virtual
              </span>
            </td>
            <td className="cell-wrap px-5 py-3.5 align-top">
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
            <td className="px-5 py-3.5 text-right align-top tabular-nums">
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
            <td className={clsx("px-5 py-3.5 text-right align-top font-semibold tabular-nums", b.available > 0 ? "text-slate-900" : "text-rose-600")}>
              {num(b.available)} <span className="text-xs font-normal text-slate-500">paket</span>
            </td>
            {data.show_sellable && <td className="px-5 py-3.5 text-right align-top tabular-nums text-slate-700">{num(b.sellable ?? 0)}</td>}
            <td className="px-5 py-3.5 align-top">
              {!b.is_active ? (
                <span className="inline-flex rounded-full border border-slate-200 px-2 py-0.5 text-[11px] text-slate-600">Nonaktif</span>
              ) : b.available > 0 ? (
                <span className="inline-flex rounded-full border border-emerald-200 px-2 py-0.5 text-[11px] text-emerald-700">Aman</span>
              ) : (
                <span className="inline-flex rounded-full border border-slate-200 px-2 py-0.5 text-[11px] text-slate-600">Habis</span>
              )}
            </td>
            <td className="px-5 py-3.5 align-top">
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
