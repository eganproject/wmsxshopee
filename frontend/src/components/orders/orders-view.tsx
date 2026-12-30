"use client";

import { useCallback, useEffect, useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import Link from "next/link";
import { ArrowDownTrayIcon, ArrowUpTrayIcon, BanknotesIcon, ChatBubbleLeftEllipsisIcon, ClockIcon, InformationCircleIcon, PlusIcon, ShoppingCartIcon } from "@heroicons/react/24/outline";
import type { ActionResult, OrderList, OrderRow as Row } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { clientApi } from "@/lib/client-api";
import { useToast } from "@/components/ui/toast";
import { useMe } from "@/lib/me-context";
import { ConfirmDialog, type ConfirmOptions } from "@/components/ui/confirm-dialog";
import { AppLink } from "@/components/ui/app-link";
import { Pagination } from "@/components/ui/pagination";
import { StatusTabs } from "./tabs";
import { SpeedSwitch } from "./speed-switch";
import { MarketplaceChips } from "./marketplace-chips";
import { Banners } from "./banners";
import { FilterChips } from "./filter-chips";
import { SearchForm } from "./search-form";
import { OrderRow } from "./order-row";
import { BulkBar, type BulkAction } from "./bulk-bar";
import { HistoryDrawer } from "./history-drawer";
import { BuyerNotesModal } from "./buyer-notes-modal";
import { useOrdersScope } from "./scope";

type Pending = { options: ConfirmOptions; run: () => Promise<ActionResult> };

/** Halaman Pesanan: tab, chip filter, pencarian, tabel dua baris per pesanan, aksi massal, panel riwayat. */
export function OrdersView({ data }: { data: OrderList }) {
  const router = useRouter();
  const { base, manual } = useOrdersScope();
  const csrfToken = useMe().csrf_token;
  const toast = useToast();
  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  const [qcNote, setQcNote] = useState("");
  const [pending, setPending] = useState<Pending | null>(null);
  const [busy, setBusy] = useState(false);
  const [history, setHistory] = useState<{ url: string; number: string } | null>(null);
  const [notesUrl, setNotesUrl] = useState<string | null>(null);
  const [, startTransition] = useTransition();

  const closeHistory = useCallback(() => setHistory(null), []);
  const closeNotes = useCallback(() => setNotesUrl(null), []);
  const cancelPending = useCallback(() => !busy && setPending(null), [busy]);

  // Pilihan hanya untuk pesanan yang masih tampil (pindah halaman / filter = reset).
  const visible = new Set(data.orders.map((o) => o.id));
  const selected = data.orders.filter((o) => selectedIds.includes(o.id));
  const allSelected = data.orders.length > 0 && selected.length === data.orders.length;

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && setSelectedIds([]);
    document.addEventListener("keydown", onKey);

    return () => document.removeEventListener("keydown", onKey);
  }, []);

  const refresh = () => startTransition(() => router.refresh());

  const runPending = async () => {
    if (!pending) return;
    setBusy(true);
    try {
      const result = await pending.run();
      toast.push(result.type, result.message, Object.keys(result.failures ?? {}).length ? result.failures : undefined);
      setSelectedIds([]);
      setQcNote("");
      refresh();
    } catch (err) {
      toast.push("error", err instanceof Error ? err.message : "Aksi gagal.");
    } finally {
      setBusy(false);
      setPending(null);
    }
  };

  const onBulk = (action: BulkAction) => {
    if (action.kind === "shipment") {
      setPending({
        options: {
          title: `Atur ${action.label} di marketplace?`,
          message: `${action.ids.length} pesanan Shopee / TikTok diatur ${action.label} dengan alamat pickup toko dan jadwal paling awal.`,
          confirmText: `Atur ${action.label}`,
        },
        run: () => clientApi<ActionResult>(data.urls.bulk_shipment, { method: "POST", json: { orders: action.ids, method: action.method } }),
      });
    } else if (action.kind === "pick") {
      setPending({
        options: {
          title: "Tandai Sedang Diambil?",
          message: `${action.ids.length} pesanan Dikonfirmasi ditandai Sedang Diambil dengan bin usulan otomatis (bin lokasi tetap dulu), sama seperti isian awal di halaman Picking. Pastikan barang sudah diambil sesuai picking list. Pesanan yang stok binnya kurang dilewati.`,
          confirmText: "Tandai Sedang Diambil",
        },
        run: () => clientApi<ActionResult>(data.urls.bulk_pick, { method: "POST", json: { orders: action.ids } }),
      });
    } else {
      setPending({
        options: {
          title: "Tandai Sudah Dicek?",
          message: `${action.ids.length} pesanan terlewat QC ditandai sudah dicek oleh Anda dengan catatan yang sama. Pastikan barang, jumlah dan bin yang dipakai sudah dicek ke packer.`,
          confirmText: "Tandai Sudah Dicek",
        },
        run: () => clientApi<ActionResult>(data.urls.bulk_qc_check, { method: "POST", json: { orders: action.ids, qc_skip_note: action.note || null } }),
      });
    }
  };

  const onResync = (order: Row) => {
    if (!order.actions.resync) return;
    const { url, confirm } = order.actions.resync;
    setPending({
      options: { title: `Sinkronkan ${order.number}?`, message: confirm, confirmText: "Sinkronkan" },
      run: () => clientApi<ActionResult>(url, { method: "POST" }),
    });
  };

  const { pagination, urls, can } = data;
  const pageHref = (page: number) => `${base}${withQuery(data.query, page > 1 ? { page: String(page) } : {})}`;

  return (
    <>
      <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex items-start gap-3">
          <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-700">
            {manual ? <BanknotesIcon className="size-5" /> : <ShoppingCartIcon className="size-5" />}
          </span>
          <div>
            <h1 className="text-xl font-semibold text-slate-900">{manual ? "Penjualan Manual" : "Pesanan"}</h1>
            <p className="mt-1 max-w-3xl text-sm text-slate-500">
              {manual
                ? "Penjualan di luar marketplace: WhatsApp, toko offline, reseller. Alurnya sama dengan pesanan lain (konfirmasi, picking, kemas, kirim), dan notanya bisa dicetak dari sini atau dari halaman pesanan."
                : "Pesanan manual, Shopee dan TikTok, juga barang keluar manual (sampel, endorse, kirim ke kantor). Konfirmasi untuk mencadangkan stok, lalu atur pengiriman, picking, kemas dan kirim."}
            </p>
          </div>
        </div>
        <div className="flex flex-wrap gap-2">
          {!manual && (
            <AppLink
              href={urls.pending_tracking}
              className="btn-secondary"
              title="Resi yang terbit sebelum hari ini tapi belum diserahkan ke kurir, dan paket yang sudah diserahkan tapi belum discan kurir."
            >
              <ClockIcon className="size-5" /> Cek Resi Pending
            </AppLink>
          )}
          <a
            href={urls.export}
            className="btn-secondary"
            title={`Mengunduh ${num(pagination.total)} pesanan sesuai tab, pencarian dan filter yang sedang dipakai. Isi file: sheet Pesanan, sheet Item (per SKU) dan sheet Info (filter yang dipakai). Centang pesanan untuk mengekspor yang dipilih saja.`}
          >
            <ArrowDownTrayIcon className="size-5" /> Ekspor Excel <span className="text-slate-500">({num(pagination.total)})</span>
          </a>
          {can.create && (
            <>
              <a href={urls.import} className="btn-secondary">
                <ArrowUpTrayIcon className="size-5" /> Impor Excel / CSV
              </a>
              <AppLink
                href={urls.create}
                className="btn-primary"
                title="Buat penjualan manual (WhatsApp, toko offline, reseller) atau barang keluar tanpa penjualan (sampel, endorse, kirim ke kantor). Jenisnya dipilih di bagian atas formulir."
              >
                <PlusIcon className="size-5" /> Pesanan Baru
              </AppLink>
            </>
          )}
        </div>
      </div>

      <SpeedSwitch data={data} />
      <StatusTabs data={data} />
      {!manual && <MarketplaceChips data={data} />}
      <Banners data={data} />

      <div className="card">
        <FilterChips data={data} />
        <SearchForm key={JSON.stringify(data.query)} data={data} />

        {data.buyer_notes && (
          <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-2 text-sm" data-testid="buyer-notes-bar">
            <p className="flex items-center gap-1 text-xs text-slate-500">
              <InformationCircleIcon className="size-4 shrink-0" />
              {data.buyer_notes.count ? `${num(data.buyer_notes.count)} pesanan di tab ini punya catatan pembeli.` : "Tidak ada pesanan dengan catatan pembeli di tab ini."}
            </p>
            <button
              type="button"
              className="btn-secondary"
              disabled={!data.buyer_notes.count}
              data-testid="buyer-notes-button"
              title="Menampilkan nomor resi dan catatan / pesan pembeli untuk pesanan Dikonfirmasi yang punya catatan saja, mengikuti filter yang sedang dipakai (toko, kurir, ekspedisi, tanggal). Pesanan tanpa catatan tidak ikut."
              onClick={() => data.buyer_notes && setNotesUrl(data.buyer_notes.url)}
            >
              <ChatBubbleLeftEllipsisIcon className="size-5" /> Catatan Pembeli <span className="text-slate-500">({num(data.buyer_notes.count)})</span>
            </button>
          </div>
        )}

        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                {can.fulfill && (
                  <th className="h-8 w-8 py-0 pl-4">
                    <input type="checkbox" aria-label="Pilih semua" checked={allSelected} onChange={(e) => setSelectedIds(e.target.checked ? data.orders.map((o) => o.id) : [])} />
                  </th>
                )}
                <th className="h-8 px-3 py-0 font-normal">
                  Barang{" "}
                  <span className="whitespace-nowrap" title="SKU dan jumlah yang dipesan. Arahkan kursor ke SKU untuk melihat nama produknya.">
                    Dipesan
                  </span>
                </th>
                <th className="h-8 px-3 py-0 font-normal">
                  <span className="whitespace-nowrap" title="Cara serah paket ke kurir (pickup / drop off), kurir, nomor resi, dan batas kirim dari marketplace.">
                    Pengiriman
                  </span>
                </th>
                <th className="h-8 px-3 py-0 font-normal">
                  <span className="whitespace-nowrap" title="Kiri: status di gudang (ikon gedung). Kanan: status di Shopee / TikTok. Arahkan kursor ke tiap label untuk artinya.">
                    Status
                  </span>
                </th>
                <th className="h-8 px-3 py-0 text-right font-normal">Aksi</th>
              </tr>
            </thead>
            {data.orders.length === 0 ? (
              <tbody>
                <tr>
                  <td colSpan={can.fulfill ? 5 : 4} className="px-4 py-16 text-center">
                    <ShoppingCartIcon className="mx-auto size-10 text-slate-300" />
                    <p className="mt-3 text-sm font-medium text-slate-900">Belum ada pesanan</p>
                    <p className="mt-1 text-sm text-slate-500">Input pesanan manual atau impor dari file Excel / CSV.</p>
                    {can.create && (
                      <AppLink href={urls.create} className="btn-primary mt-4">
                        <PlusIcon className="size-5" /> Buat Pesanan
                      </AppLink>
                    )}
                  </td>
                </tr>
              </tbody>
            ) : (
              data.orders.map((order) => (
                <OrderRow
                  key={order.id}
                  order={order}
                  canFulfill={can.fulfill}
                  selected={selectedIds.includes(order.id)}
                  onSelect={(checked) => setSelectedIds((ids) => (checked ? [...ids.filter((id) => visible.has(id)), order.id] : ids.filter((id) => id !== order.id)))}
                  onHistory={() => setHistory({ url: order.actions.history, number: order.number })}
                  onResync={() => onResync(order)}
                />
              ))
            )}
          </table>
        </div>

        {selected.length > 0 && <div className="h-24" aria-hidden="true" />}

        {pagination.total > data.options.per_page[0] && (
          <div className="flex flex-col gap-3 border-t border-slate-100 px-5 py-4 lg:flex-row lg:items-center">
            <span className="text-sm text-slate-500">Total {num(pagination.total)}</span>
            <div className="flex-1">
              <Pagination current={pagination.current_page} last={pagination.last_page} total={pagination.total} from={pagination.from} to={pagination.to} href={pageHref} />
            </div>
          </div>
        )}
      </div>

      <p className="mt-3 text-xs text-slate-400">
        Tampilan baru.{" "}
        <Link href={urls.blade} className="hover:underline">
          Buka tampilan lama
        </Link>
      </p>

      {can.fulfill && <BulkBar data={data} selected={selected} csrfToken={csrfToken} qcNote={qcNote} onQcNote={setQcNote} onAction={onBulk} onClear={() => setSelectedIds([])} />}
      <ConfirmDialog options={pending?.options ?? null} onConfirm={runPending} onCancel={cancelPending} busy={busy} />
      {/* key per URL: state (data, error, baris terbuka) selalu mulai bersih saat ganti pesanan. */}
      <HistoryDrawer key={history?.url ?? "none"} url={history?.url ?? null} number={history?.number ?? ""} onClose={closeHistory} />
      <BuyerNotesModal key={notesUrl ?? "none"} url={notesUrl} onClose={closeNotes} />
    </>
  );
}
