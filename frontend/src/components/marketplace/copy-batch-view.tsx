"use client";

import { useEffect, useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { ArrowPathIcon, DocumentDuplicateIcon, PlusIcon } from "@heroicons/react/24/outline";
import type { CopyBatchPage, MasterResult } from "@/lib/types";
import { clientApi } from "@/lib/client-api";
import { num } from "@/lib/format";
import { appHref, AppLink } from "@/components/ui/app-link";
import { useToast } from "@/components/ui/toast";
import { MarketplacePageHead } from "./marketplace-page";

const TONES: Record<string, string> = {
  pending: "bg-slate-100 text-slate-600",
  running: "bg-sky-50 text-sky-700",
  success: "bg-emerald-50 text-emerald-700",
  failed: "bg-rose-50 text-rose-700",
};

/** Hasil satu batch salin produk (padanan marketplace/copy-products/show.blade.php); memuat ulang sendiri selama batch berjalan. */
export function CopyBatchView({ data }: { data: CopyBatchPage }) {
  const router = useRouter();
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const [, startTransition] = useTransition();

  useEffect(() => {
    if (data.done) return;
    const timer = setInterval(() => startTransition(() => router.refresh()), 5000);

    return () => clearInterval(timer);
  }, [data.done, router]);

  async function retry() {
    setBusy(true);
    try {
      const result = await clientApi<MasterResult>(data.urls.retry, { method: "POST" });
      toast.push(result.type, result.message);
      const next = result.redirect ? appHref(result.redirect) : null;
      if (next) router.push(next);
      else startTransition(() => router.refresh());
    } catch (e) {
      toast.push("error", e instanceof Error ? e.message : "Gagal menyalin ulang.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <>
      <MarketplacePageHead
        title={`Salin Produk: ${data.source.name} → ${data.target.name}`}
        description={`Dimulai ${data.created_at}${data.user ? ` oleh ${data.user}` : ""}. Status tayang: ${data.item_status_label}. Stok awal: ${data.stock_mode_label}.`}
        icon={DocumentDuplicateIcon}
        crumb={{ label: "Salin Produk", href: data.urls.index }}
        current={`Batch #${data.id}`}
      >
        {data.can_retry && (
          <button type="button" className="btn-secondary" disabled={busy} onClick={retry} data-testid="copy-retry">
            <ArrowPathIcon className={clsx("size-5", busy && "animate-spin")} /> Salin Ulang yang Gagal
          </button>
        )}
        <AppLink href={data.urls.index} className="btn-secondary">
          <PlusIcon className="size-5" /> Salin Produk Lain
        </AppLink>
      </MarketplacePageHead>

      {!data.done && (
        <div className="mb-4 flex gap-3 rounded-md border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-800" role="status" data-auto-refresh>
          <ArrowPathIcon className="mt-0.5 size-5 shrink-0 animate-spin" />
          <p>
            Produk sedang disalin di latar belakang ({data.status_label}). Halaman ini memuat ulang sendiri tiap 5 detik. Butuh worker antrean yang berjalan; bila tidak bergerak lebih dari 20 menit,
            cek Riwayat Sinkron › Job antrean.
          </p>
        </div>
      )}

      <div className="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-testid="copy-summary">
        <div className="card px-4 py-3">
          <p className="text-xs text-slate-500">Produk disalin</p>
          <p className="text-xl font-semibold text-slate-900 tabular-nums">{num(data.total)}</p>
        </div>
        <div className="card px-4 py-3">
          <p className="text-xs text-slate-500">Berhasil</p>
          <p className="text-xl font-semibold text-emerald-700 tabular-nums">{num(data.succeeded)}</p>
        </div>
        <div className="card px-4 py-3">
          <p className="text-xs text-slate-500">Gagal</p>
          <p className={clsx("text-xl font-semibold tabular-nums", data.failed ? "text-rose-600" : "text-slate-900")}>{num(data.failed)}</p>
        </div>
        <div className="card px-4 py-3">
          <p className="text-xs text-slate-500">Menunggu / menyalin</p>
          <p className="text-xl font-semibold text-slate-900 tabular-nums">{num(data.pending)}</p>
        </div>
      </div>

      <div className="card">
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className="h-8 px-4 py-0 font-normal">Produk sumber</th>
                <th className="h-8 px-4 py-0 font-normal">Status</th>
                <th className="h-8 px-4 py-0 font-normal">Produk baru di {data.target.name}</th>
                <th className="h-8 px-4 py-0 font-normal">Keterangan</th>
              </tr>
            </thead>
            <tbody>
              {data.items.map((item) => (
                <tr key={item.id} className="border-t border-slate-100" data-testid="copy-item">
                  <td className="px-4 py-2">
                    <a href={item.source_url} target="_blank" rel="noopener" className="font-medium text-slate-900 hover:underline">
                      {item.name}
                    </a>
                    <p className="text-xs text-slate-500">
                      ID {item.item_id}
                      {item.sku ? ` · SKU ${item.sku}` : ""}
                    </p>
                  </td>
                  <td className="px-4 py-2">
                    <span className={clsx("inline-flex items-center rounded-full px-2 py-0.5 text-xs", TONES[item.status] ?? "bg-slate-100 text-slate-600")}>{item.status_label}</span>
                  </td>
                  <td className="px-4 py-2">
                    {item.target_item_id && item.target_url ? (
                      <>
                        <a href={item.target_url} target="_blank" rel="noopener" className="text-slate-900 hover:underline">
                          ID {item.target_item_id}
                        </a>
                        {item.models_count ? <span className="text-xs text-slate-500"> · {num(item.models_count)} variasi</span> : null}
                      </>
                    ) : (
                      <span className="text-slate-400">-</span>
                    )}
                  </td>
                  <td className="max-w-md px-4 py-2 text-xs text-slate-600">{item.message || "-"}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {data.done && data.succeeded > 0 && (
        <p className="mt-4 text-sm text-slate-500">
          Produk baru sudah masuk daftar{" "}
          <AppLink href={data.urls.channel_products} className="font-medium text-slate-900 underline underline-offset-2">
            Produk Channel
          </AppLink>{" "}
          toko tujuan; SKU yang sama dengan SKU Optima sudah terpetakan otomatis. Periksa harga, deskripsi dan jasa kirim di Seller Centre bila perlu.
        </p>
      )}
    </>
  );
}
